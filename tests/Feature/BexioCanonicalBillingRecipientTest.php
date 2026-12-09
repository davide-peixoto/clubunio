<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\BexioContactClient;
use App\ClubUnio\Services\BexioContactPayload;
use App\ClubUnio\Services\BexioContactSyncService;
use App\ClubUnio\Services\BexioDispatchTrialService;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\BexioPayloadBuilder;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\InvoiceTaxService;
use App\ClubUnio\Services\MemberBillingRecipientService;
use App\ClubUnio\Services\MemberCampaignService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BexioCanonicalBillingRecipientTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private Member $member;

    private BexioBillingRecipientService $billing;

    private BexioContactSyncService $sync;

    private BexioContactPayload $payload;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [1],
            'clubunio-bexio-contacts.enabled' => true, 'clubunio-bexio-contacts.allow_writes' => false,
            'clubunio-bexio-contacts.automatic' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,slug TEXT,name TEXT,accounting_provider TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.accounts(id INTEGER PRIMARY KEY,active INTEGER,api_only INTEGER DEFAULT 0,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.tenant_accounts(tenant_id INTEGER,account_id INTEGER,role TEXT);
CREATE TABLE clubora.billing_recipients(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,email_field TEXT);
CREATE TABLE clubora.countries(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,code TEXT);
CREATE TABLE clubora.members(id INTEGER PRIMARY KEY,tenant_id INTEGER,legacy_id INTEGER,member_number INTEGER,
 company TEXT,first_name TEXT,last_name TEXT,email TEXT,mother_name TEXT,mother_email TEXT,father_name TEXT,father_email TEXT,
 birth_date TEXT,street TEXT,house_number TEXT,postal_code TEXT,city TEXT,country_id INTEGER,phone_private TEXT,phone_business TEXT,mobile TEXT,website TEXT,
 billing_recipient_id INTEGER,billing_recipient_mode TEXT DEFAULT 'legacy',billing_representative_id INTEGER,billing_recipient_revision INTEGER DEFAULT 0,
 bexio_contact_id INTEGER,billing_bexio_contact_id INTEGER,billing_bexio_revision INTEGER DEFAULT 1,billing_bexio_identity_hash TEXT,
 archived_at TEXT,internal_note TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.representative_relation_types(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,revision INTEGER,name_de TEXT,name_en TEXT);
CREATE TABLE clubora.canonical_contacts(id INTEGER PRIMARY KEY,tenant_id INTEGER,kind TEXT,name TEXT,contact_name TEXT,email TEXT,login_email TEXT,revision INTEGER);
CREATE TABLE clubora.member_representatives(id INTEGER PRIMARY KEY,tenant_id INTEGER,member_id INTEGER,contact_id INTEGER,relation_type_id INTEGER,
 is_legal INTEGER,state TEXT,approved_by INTEGER,approved_at TEXT,valid_from TEXT,valid_until TEXT,revision INTEGER,right_billing INTEGER DEFAULT 0,login_enabled INTEGER DEFAULT 0);
CREATE TABLE clubora.tenant_settings(id INTEGER PRIMARY KEY,tenant_id INTEGER,area TEXT,key TEXT,enabled INTEGER,encrypted_value TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.sync_work_items(id INTEGER PRIMARY KEY,tenant_id INTEGER,operation TEXT,object_id INTEGER,deduplication_key TEXT,
 connection_hash TEXT,encrypted_payload TEXT,created_by INTEGER,state TEXT DEFAULT 'pending',revision INTEGER DEFAULT 1,attempts INTEGER DEFAULT 0,
 lease_token TEXT,lease_until TEXT,error_code TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.sync_work_events(id INTEGER PRIMARY KEY,work_item_id INTEGER,actor_id INTEGER,event TEXT,code TEXT,encrypted_note TEXT);
CREATE TABLE clubora.bexio_contact_operations(id INTEGER PRIMARY KEY,tenant_id INTEGER,member_id INTEGER,work_item_id INTEGER UNIQUE,
 connection_hash TEXT,projection_hash TEXT,state TEXT DEFAULT 'prepared',remote_id INTEGER,original_contact_id INTEGER,payload_encrypted TEXT,
 created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.object_changes(id INTEGER PRIMARY KEY,tenant_id INTEGER,actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT);
CREATE TABLE clubora.invoices(id INTEGER PRIMARY KEY,tenant_id INTEGER,member_id INTEGER,net_amount TEXT,bexio_invoice_id INTEGER);
SQL);
        $this->table('tenants')->insert([['id' => 1, 'slug' => 'own', 'name' => 'Synthetic', 'accounting_provider' => 'bexio'],
            ['id' => 2, 'slug' => 'foreign', 'name' => 'Foreign', 'accounting_provider' => 'bexio']]);
        $this->table('accounts')->insert(['id' => 1, 'active' => true]);
        $this->table('tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'admin']);
        $this->table('billing_recipients')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true, 'email_field' => 'mother_email']);
        $this->table('members')->insert(['id' => 1, 'tenant_id' => 1, 'legacy_id' => 42, 'member_number' => 42,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'email' => 'member@example.invalid', 'birth_date' => '2018-01-01',
            'mother_name' => 'Legacy Guardian', 'mother_email' => 'legacy@example.invalid', 'billing_recipient_id' => 1,
            'billing_recipient_mode' => 'representative', 'billing_representative_id' => 10, 'billing_recipient_revision' => 1,
            'bexio_contact_id' => 91, 'billing_bexio_contact_id' => 999]);
        $this->table('representative_relation_types')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true, 'revision' => 1, 'name_de' => 'Test', 'name_en' => 'Test']);
        $this->table('canonical_contacts')->insert(['id' => 20, 'tenant_id' => 1, 'kind' => 'person', 'name' => 'Nominated Guardian', 'email' => 'nominee@example.invalid', 'revision' => 1]);
        $this->table('member_representatives')->insert(['id' => 10, 'tenant_id' => 1, 'member_id' => 1, 'contact_id' => 20, 'relation_type_id' => 1,
            'is_legal' => true, 'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00', 'revision' => 1]);
        $this->table('invoices')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 1, 'net_amount' => '250.00', 'bexio_invoice_id' => 987]);
        foreach (['BEXIO_ACTIVE' => 'true', 'BEXIO_USER_ID' => '21', 'BEXIO_OWNER_ID' => '22', 'BEXIO_MWST_TYPE' => '2',
            'BEXIO_LANGUAGE_ID' => '1', 'BEXIO_BANK_ACCOUNT_ID' => '1', 'BEXIO_CURRENCY_ID' => '1', 'BEXIO_PAYMENT_TYPE_ID' => '1',
            'BEXIO_INVOICE_DUE_DAYS' => '30', 'BEXIO_UNIT_ID' => '1', 'BEXIO_TAX_ID' => '1'] as $key => $value) {
            $this->table('tenant_settings')->insert(['tenant_id' => 1, 'area' => 'bexio', 'key' => $key, 'enabled' => true, 'encrypted_value' => Crypt::encryptString($value)]);
        }
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->member = Member::findOrFail(1);
        $this->billing = app(BexioBillingRecipientService::class);
        $this->sync = app(BexioContactSyncService::class);
        $this->payload = new BexioContactPayload(\Mockery::mock(BexioContactClient::class));
        $this->mock(BexioSandboxFixtureService::class, fn ($mock) => $mock->shouldReceive('optionalConnectionHash')->andReturn('synthetic-connection'));
        Carbon::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function table(string $table)
    {
        return $this->db->table('clubora.'.$table);
    }

    private function reject(callable $run, string $class = ValidationException::class): \Throwable
    {
        try {
            $run();
        } catch (\Throwable $error) {
            $this->assertInstanceOf($class, $error);

            return $error;
        }
        $this->fail('Expected rejection: '.$class);
    }

    public function test_canonical_identity_uses_the_parent_service_and_keeps_member_contact_ownership(): void
    {
        $identity = $this->billing->identity($this->member);
        $this->assertSame(app(MemberBillingRecipientService::class)->identity($this->member), $identity);
        $this->assertSame(10, $identity['representative_id']);
        $this->assertSame('nominee@example.invalid', $identity['email']);
        $this->assertSame(91, $this->billing->resolve($this->member));
        $this->assertSame(999, (int) $this->member->fresh()->billing_bexio_contact_id);
        $payload = $this->payload->build($this->tenant, $this->member);
        $this->assertSame('42', $payload['nr']);
        $this->assertSame('Member', $payload['name_1']);
        $this->assertSame('Synthetic', $payload['name_2']);
        $this->assertSame('Nominated Guardian', $payload['address_addition']);
        $this->assertSame('nominee@example.invalid', $payload['mail']);
        $this->assertStringNotContainsString('legacy@example.invalid', json_encode($payload));
    }

    public function test_canonical_self_clears_old_delivery_line_and_keeps_own_identity(): void
    {
        $this->table('members')->where('id', 1)->update(['birth_date' => '1990-01-01', 'billing_recipient_mode' => 'self', 'billing_representative_id' => null]);
        $identity = $this->billing->identity($this->member);
        $this->assertNull($identity['recipient_id']);
        $this->assertSame('email', $identity['field']);
        $payload = $this->payload->build($this->tenant, $this->member);
        $this->assertSame('member@example.invalid', $payload['mail']);
        $this->assertNull($payload['address_addition']);
        $this->assertSame('Member', $payload['name_1']);
    }

    public function test_contact_mutation_is_read_fresh_even_when_member_relations_were_loaded(): void
    {
        $this->member->load('billingRecipient');
        $this->billing->identity($this->member);
        $this->table('canonical_contacts')->where('id', 20)->update(['name' => 'Changed Nominee', 'email' => 'changed@example.invalid', 'revision' => 2]);
        $payload = $this->payload->build($this->tenant, $this->member);
        $this->assertSame('changed@example.invalid', $payload['mail']);
        $this->assertSame('Changed Nominee', $payload['address_addition']);
        $this->assertSame('Member', $payload['name_1']);
        $this->assertSame(91, $this->billing->resolve($this->member));
    }

    public function test_minor_self_selection_uses_own_email_and_never_legacy_parent(): void
    {
        $this->table('members')->where('id', 1)->update(['billing_recipient_mode' => 'self', 'billing_representative_id' => null]);
        $this->assertSame(91, $this->billing->resolve($this->member));
        $payload = $this->payload->build($this->tenant, $this->member);
        $this->assertSame('member@example.invalid', $payload['mail']);
        $this->assertNull($payload['address_addition']);
    }

    public function test_flag_off_retains_exact_old_identity_version_projection_and_payload_shape(): void
    {
        config(['clubunio-representatives.enabled' => false]);
        $identity = ['recipient_id' => 1, 'field' => 'mother_email', 'name' => 'Legacy Guardian', 'email' => 'legacy@example.invalid'];
        $this->assertSame($identity, $this->billing->identity($this->member));
        $version = hash('sha256', json_encode([$this->member->getAttributes(), $this->member->billingRecipient->getAttributes()], JSON_THROW_ON_ERROR));
        $this->assertSame($version, $this->billing->version($this->member));
        $old = ['company', 'first_name', 'last_name', 'street', 'house_number', 'postal_code', 'city', 'country_id', 'email',
            'mother_email', 'father_email', 'billing_recipient_id', 'phone_private', 'phone_business', 'mobile', 'website'];
        $projection = hash('sha256', json_encode([$this->member->only($old), 'mother_email', null], JSON_THROW_ON_ERROR));
        $this->assertSame($projection, $this->sync->projection($this->member));
        $this->assertSame([], $this->billing->invoiceSnapshot($this->member));
        $payload = $this->payload->build($this->tenant, $this->member);
        $this->assertSame('legacy@example.invalid', $payload['mail']);
        $this->assertArrayNotHasKey('address_addition', $payload);
    }

    public function test_flag_off_needs_neither_new_member_columns_nor_canonical_tables(): void
    {
        config(['clubunio-representatives.enabled' => false]);
        foreach (['member_representatives', 'canonical_contacts', 'representative_relation_types'] as $table) {
            $this->db->statement('DROP TABLE clubora.'.$table);
        }
        foreach (['billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision'] as $column) {
            $this->db->statement('ALTER TABLE clubora.members DROP COLUMN '.$column);
        }
        $member = $this->member->fresh();
        $this->assertSame('legacy@example.invalid', $this->billing->identity($member)['email']);
        $this->assertNotEmpty($this->billing->version($member));
        $this->assertNotEmpty($this->sync->projection($member));
        $this->assertSame([], $this->sync->rememberRecipient($this->actor, $this->tenant, 10));
        $this->assertSame('legacy@example.invalid', $this->payload->build($this->tenant, $member)['mail']);
    }

    public function test_enabled_other_tenant_retains_legacy_without_loading_canonical_tables(): void
    {
        config(['clubunio-representatives.tenant_ids' => [2]]);
        $this->db->statement('DROP TABLE clubora.member_representatives');
        $this->assertFalse($this->billing->canonicalEnabled($this->member));
        $this->assertSame('legacy@example.invalid', $this->billing->identity($this->member)['email']);
        $this->assertSame([], $this->billing->invoiceSnapshot($this->member));
    }

    public function test_unreviewed_legacy_and_invalid_representatives_fail_before_contact_payload_or_provider(): void
    {
        $this->table('members')->where('id', 1)->update(['billing_recipient_mode' => 'legacy']);
        $error = $this->reject(fn () => $this->billing->identity($this->member));
        $this->assertSame(trans('billing_recipients.migration_required'), $error->errors()['contact_id'][0]);
        $this->reject(fn () => $this->billing->invoiceSnapshot($this->member));
        $this->reject(fn () => $this->payload->build($this->tenant, $this->member), \RuntimeException::class);
        $this->table('members')->where('id', 1)->update(['billing_recipient_mode' => 'representative']);
        foreach ([['state' => 'revoked'], ['state' => 'pending'], ['approved_by' => null], ['approved_at' => null],
            ['valid_from' => '2026-12-01'], ['valid_until' => '2026-11-29'], ['is_legal' => false], ['tenant_id' => 2], ['member_id' => 2]] as $change) {
            $before = (array) $this->table('member_representatives')->where('id', 10)->first();
            $this->table('member_representatives')->where('id', 10)->update($change);
            $this->reject(fn () => $this->billing->resolve($this->member));
            $this->reject(fn () => $this->payload->build($this->tenant, $this->member), \RuntimeException::class);
            $this->table('member_representatives')->where('id', 10)->update($before);
        }
    }

    public function test_foreign_contact_inactive_type_and_bad_email_are_rejected_by_real_canonical_identity(): void
    {
        foreach ([['tenant_id' => 2], ['email' => 'not-an-email'], ['name' => '']] as $change) {
            $before = (array) $this->table('canonical_contacts')->where('id', 20)->first();
            $this->table('canonical_contacts')->where('id', 20)->update($change);
            $this->reject(fn () => $this->billing->identity($this->member));
            $this->table('canonical_contacts')->where('id', 20)->update($before);
        }
        $this->table('representative_relation_types')->where('id', 1)->update(['active' => false]);
        $this->reject(fn () => $this->billing->identity($this->member));
    }

    public function test_stale_relations_do_not_hide_contact_revision_or_authority_mutations(): void
    {
        $this->member->load('billingRecipient');
        foreach ([
            fn () => $this->table('canonical_contacts')->where('id', 20)->update(['email' => 'changed@example.invalid', 'revision' => 2]),
            fn () => $this->table('member_representatives')->where('id', 10)->update(['revision' => 2]),
            fn () => $this->table('member_representatives')->where('id', 10)->update(['approved_at' => '2026-11-30 10:00:00']),
        ] as $change) {
            $version = $this->billing->version($this->member);
            $projection = $this->sync->projection($this->member);
            $snapshot = $this->billing->invoiceSnapshot($this->member);
            $change();
            $this->assertNotSame($version, $this->billing->version($this->member));
            $this->assertNotSame($projection, $this->sync->projection($this->member));
            $this->assertNotSame($snapshot, $this->billing->invoiceSnapshot($this->member));
        }
        $version = $this->billing->version($this->member);
        $projection = $this->sync->projection($this->member);
        $this->table('member_representatives')->where('id', 10)->update(['state' => 'revoked']);
        $this->assertNotSame($version, $this->billing->version($this->member));
        $this->assertNotSame($projection, $this->sync->projection($this->member));
        $this->reject(fn () => $this->billing->invoiceSnapshot($this->member));
    }

    public function test_new_unselected_options_and_calendar_day_do_not_drop_existing_delivery_projection(): void
    {
        $projection = $this->sync->projection($this->member);
        $version = $this->billing->version($this->member);
        $this->table('canonical_contacts')->insert(['id' => 30, 'tenant_id' => 1, 'kind' => 'person', 'name' => 'New Option', 'email' => 'option@example.invalid', 'revision' => 1]);
        $this->table('member_representatives')->insert(['id' => 11, 'tenant_id' => 1, 'member_id' => 1, 'contact_id' => 30, 'relation_type_id' => 1,
            'is_legal' => true, 'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00', 'revision' => 1]);
        $this->assertSame($projection, $this->sync->projection($this->member));
        $this->assertNotSame($version, $this->billing->version($this->member));
        $version = $this->billing->version($this->member);
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        $this->assertSame($projection, $this->sync->projection($this->member));
        $this->assertNotSame($version, $this->billing->version($this->member));
        $this->table('representative_relation_types')->where('id', 1)->update(['revision' => 2]);
        $this->assertSame($projection, $this->sync->projection($this->member));
        $this->table('representative_relation_types')->where('id', 1)->update(['active' => false]);
        $this->assertNotSame($projection, $this->sync->projection($this->member));
        $this->reject(fn () => $this->billing->invoiceSnapshot($this->member));
    }

    public function test_expiry_without_row_mutation_changes_projection_and_invoice_binding(): void
    {
        $this->table('member_representatives')->where('id', 10)->update(['valid_until' => '2026-11-30']);
        $projection = $this->sync->projection($this->member);
        $snapshot = $this->billing->invoiceSnapshot($this->member);
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        $this->assertNotSame($projection, $this->sync->projection($this->member));
        $this->assertArrayHasKey('billing_recipient_version', $snapshot);
        $this->reject(fn () => $this->billing->invoiceSnapshot($this->member));
        $this->reject(fn () => $this->billing->resolve($this->member));
    }

    public function test_member_nomination_mutation_is_remembered_as_internal_work_only(): void
    {
        $before = $this->member->getAttributes();
        $this->member->forceFill(['billing_recipient_revision' => 2])->save();
        $id = $this->sync->remember($this->actor, $this->tenant, $this->member, $before);
        $this->assertIsInt($id);
        $row = $this->table('sync_work_items')->find($id);
        $this->assertSame('pending', $row->state);
        $this->assertSame('member_contact', $row->operation);
        $this->assertStringNotContainsString('nominee@example.invalid', $row->encrypted_payload);
        $this->assertSame(0, $this->table('bexio_contact_operations')->count());
        $this->assertNull($this->sync->remember($this->actor, $this->tenant, $this->member, $this->member->getAttributes()));
    }

    public function test_hook_does_not_activate_contact_sync_or_write_provider_operations(): void
    {
        config(['clubunio-bexio-contacts.enabled' => false]);
        $this->assertSame([], $this->sync->rememberRecipient($this->actor, $this->tenant, 10));
        $this->assertSame(0, $this->table('sync_work_items')->count());
        config(['clubunio-bexio-contacts.enabled' => true]);
        $this->table('tenants')->where('id', 1)->update(['accounting_provider' => 'none']);
        $this->assertSame([], $this->sync->rememberRecipient($this->actor, $this->tenant, 10));
        $this->assertSame(0, $this->table('sync_work_items')->count());
        $this->assertSame(0, $this->table('bexio_contact_operations')->count());
    }

    public function test_revoke_still_records_repairable_work_if_bexio_setting_is_unreadable(): void
    {
        $this->table('tenant_settings')->where('key', 'BEXIO_ACTIVE')->update(['encrypted_value' => 'synthetic-invalid-ciphertext']);
        $this->table('member_representatives')->where('id', 10)->update(['state' => 'revoked', 'revision' => 2]);
        $ids = $this->sync->rememberRecipient($this->actor, $this->tenant, 10);
        $this->assertCount(1, $ids);
        $this->assertSame('revoked', $this->table('member_representatives')->where('id', 10)->value('state'));
        $this->assertSame('pending', $this->table('sync_work_items')->sole()->state);
        $this->assertSame(0, $this->table('bexio_contact_operations')->count());
    }

    public function test_revoke_hook_enqueues_only_selected_members_with_same_transaction_rollback(): void
    {
        $this->table('members')->insert(['id' => 2, 'tenant_id' => 1, 'billing_recipient_mode' => 'self', 'billing_representative_id' => null]);
        $this->table('members')->insert(['id' => 3, 'tenant_id' => 2, 'billing_recipient_mode' => 'representative', 'billing_representative_id' => 10]);
        $this->db->beginTransaction();
        $this->table('member_representatives')->where('id', 10)->update(['state' => 'revoked', 'revision' => 2]);
        $ids = $this->sync->rememberRecipient($this->actor, $this->tenant, 10);
        $this->assertCount(1, $ids);
        $this->assertSame(1, $this->table('sync_work_items')->sole()->object_id);
        $this->reject(fn () => $this->billing->resolve($this->member));
        $this->db->rollBack();
        $this->assertSame('approved', $this->table('member_representatives')->where('id', 10)->value('state'));
        $this->assertSame(0, $this->table('sync_work_items')->count());
        $this->assertSame(0, $this->table('sync_work_events')->count());
    }

    public function test_shared_contact_hook_reads_all_current_nominations_in_the_tenant_not_only_the_edited_row(): void
    {
        $this->table('canonical_contacts')->insert(['id' => 30, 'tenant_id' => 1, 'kind' => 'person', 'name' => 'Other', 'email' => 'other@example.invalid', 'revision' => 1]);
        $this->table('members')->insert(['id' => 2, 'tenant_id' => 1, 'legacy_id' => 43, 'first_name' => 'Sibling', 'last_name' => 'Member',
            'birth_date' => '2018-01-01', 'billing_recipient_mode' => 'representative', 'billing_representative_id' => 11, 'billing_recipient_revision' => 1]);
        $this->table('members')->insert(['id' => 3, 'tenant_id' => 2, 'billing_recipient_mode' => 'representative', 'billing_representative_id' => 12]);
        $this->table('members')->insert(['id' => 4, 'tenant_id' => 1, 'billing_recipient_mode' => 'self']);
        $this->table('member_representatives')->insert(['id' => 11, 'tenant_id' => 1, 'member_id' => 2, 'contact_id' => 20, 'relation_type_id' => 1,
            'is_legal' => true, 'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00', 'revision' => 1]);
        $this->table('member_representatives')->insert(['id' => 12, 'tenant_id' => 2, 'member_id' => 3, 'contact_id' => 20, 'relation_type_id' => 1,
            'is_legal' => true, 'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00', 'revision' => 1]);
        $this->member->load('representatives');
        // The edited representative no longer uses this shared contact; the sibling still does.
        $this->table('member_representatives')->where('id', 10)->update(['contact_id' => 30, 'revision' => 2]);
        $this->table('canonical_contacts')->where('id', 20)->update(['email' => 'shared-changed@example.invalid', 'revision' => 2]);
        $this->db->beginTransaction();
        $ids = $this->sync->rememberContact($this->actor, $this->tenant, 20);
        $this->assertCount(1, $ids);
        $work = $this->table('sync_work_items')->sole();
        $this->assertSame(1, $work->tenant_id);
        $this->assertSame(2, $work->object_id);
        $this->assertSame('member_contact', $work->operation);
        $this->assertSame($this->sync->projection(Member::findOrFail(2)), json_decode(Crypt::decryptString($work->encrypted_payload), true)['projection']);
        $this->assertSame(0, $this->table('bexio_contact_operations')->count());
        $this->db->rollBack();
        $this->assertSame(0, $this->table('sync_work_items')->count());
        $this->assertSame(0, $this->table('sync_work_events')->count());
    }

    public function test_shared_contact_hook_is_bounded_and_does_not_partially_enqueue(): void
    {
        $members = [];
        $representatives = [];
        for ($id = 2; $id <= 501; $id++) {
            $members[] = ['id' => $id, 'tenant_id' => 1, 'billing_recipient_mode' => 'representative', 'billing_representative_id' => 10000 + $id];
            $representatives[] = ['id' => 10000 + $id, 'tenant_id' => 1, 'member_id' => $id, 'contact_id' => 20];
        }
        foreach (array_chunk($members, 100) as $chunk) {
            $this->table('members')->insert($chunk);
        }
        foreach (array_chunk($representatives, 100) as $chunk) {
            $this->table('member_representatives')->insert($chunk);
        }
        $error = $this->reject(fn () => $this->sync->rememberContact($this->actor, $this->tenant, 20), HttpException::class);
        $this->assertSame(422, $error->getStatusCode());
        $this->assertSame(0, $this->table('sync_work_items')->count());
        $this->assertSame(0, $this->table('sync_work_events')->count());
    }

    public function test_unrelated_member_edit_does_not_discard_prepared_delivery_work_without_a_replacement(): void
    {
        $projection = $this->sync->projection($this->member);
        $before = $this->member->getAttributes();
        $this->member->forceFill(['internal_note' => 'Unrelated synthetic note'])->save();
        $this->assertSame($projection, $this->sync->projection($this->member->fresh()));
        $this->assertNull($this->sync->remember($this->actor, $this->tenant, $this->member, $before));
        $this->member->forceFill(['birth_date' => '2017-01-01'])->save();
        $this->assertNotSame($projection, $this->sync->projection($this->member->fresh()));
        $this->assertIsInt($this->sync->remember($this->actor, $this->tenant, $this->member, $before));
    }

    public function test_prepared_operation_is_superseded_on_expiry_without_any_provider_call(): void
    {
        $this->table('member_representatives')->where('id', 10)->update(['valid_until' => '2026-11-30']);
        $workId = $this->sync->remember($this->actor, $this->tenant, $this->member, null);
        $work = $this->table('sync_work_items')->find($workId);
        $input = json_decode(Crypt::decryptString($work->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
        $this->table('bexio_contact_operations')->insert(['tenant_id' => 1, 'member_id' => 1, 'work_item_id' => $workId,
            'connection_hash' => 'synthetic-connection', 'projection_hash' => $input['projection'], 'state' => 'prepared']);
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        $this->mock(BexioContactClient::class, fn ($mock) => $mock->shouldNotReceive('get', 'findByNumber', 'create', 'update'));
        $this->assertTrue($this->sync->process($this->actor, $this->tenant, $work, $input));
        $this->assertSame('superseded', $this->table('bexio_contact_operations')->sole()->state);
    }

    public function test_foreign_bexio_contact_mapping_is_forbidden_but_legacy_mapping_can_be_cleared(): void
    {
        $version = $this->billing->version($this->member);
        $error = $this->reject(fn () => $this->billing->save($this->actor, $this->tenant, 1,
            ['version' => $version, 'contact_id' => 12345, 'confirmed' => true]));
        $this->assertSame(trans('billing_recipients.provider_contact_mapping_forbidden'), $error->errors()['contact_id'][0]);
        $this->billing->save($this->actor, $this->tenant, 1, ['version' => $version, 'contact_id' => null, 'confirmed' => true]);
        $this->assertNull($this->member->fresh()->billing_bexio_contact_id);
        $this->assertSame(91, (int) $this->member->fresh()->bexio_contact_id);
    }

    public function test_invoice_payload_still_uses_member_contact_and_existing_invoice_is_untouched(): void
    {
        $before = (array) $this->table('invoices')->where('id', 1)->first();
        $invoice = new Invoice;
        $invoice->forceFill(['id' => 99, 'tenant_id' => 1, 'member_id' => 1, 'tax_mode' => 'exempt', 'created_at' => '2026-11-30 12:00:00']);
        $invoice->setRelation('member', $this->member);
        $request = app(BexioPayloadBuilder::class)->build($this->tenant, $invoice, [['description' => 'Synthetic', 'net' => 25000, 'article' => null]], 25000);
        $this->assertSame(91, $request['payload']['contact_id']);
        $this->assertSame((array) $this->table('invoices')->where('id', 1)->first(), $before);
        $this->assertSame(987, $this->table('invoices')->where('id', 1)->value('bexio_invoice_id'));
    }

    public function test_integrated_invoice_trial_rejects_contact_change_even_when_bexio_request_is_identical(): void
    {
        foreach (['active INTEGER DEFAULT 1', 'legacy_id INTEGER', 'workflow_status_id INTEGER', 'tax_mode TEXT',
            'rounding_cents INTEGER', 'created_at TEXT', 'updated_at TEXT'] as $column) {
            $this->db->statement('ALTER TABLE clubora.invoices ADD COLUMN '.$column);
        }
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.invoice_workflow_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,code TEXT);
CREATE TABLE clubora.invoice_lines(id INTEGER PRIMARY KEY,tenant_id INTEGER,invoice_id INTEGER,active INTEGER,gross_amount TEXT,
 discount TEXT,net_amount TEXT,description TEXT,bexio_product_id INTEGER,bexio_catalog_article_id INTEGER,bexio_catalog_tax_id INTEGER,tax_snapshot TEXT);
CREATE TABLE clubora.bexio_dispatch_trials(id INTEGER PRIMARY KEY,tenant_id INTEGER,actor_id INTEGER,object_type TEXT,object_id INTEGER,
 fingerprint TEXT,state TEXT,created_at TEXT,sandbox_recipient_id INTEGER);
SQL);
        $this->table('invoice_workflow_statuses')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true, 'code' => 'released']);
        $this->table('invoices')->insert(['id' => 99, 'tenant_id' => 1, 'member_id' => 1, 'active' => true, 'workflow_status_id' => 1,
            'tax_mode' => 'exempt', 'rounding_cents' => 0, 'created_at' => '2026-11-30 12:00:00']);
        $this->table('invoice_lines')->insert(['id' => 1, 'tenant_id' => 1, 'invoice_id' => 99, 'active' => true,
            'gross_amount' => '250.00', 'discount' => '0.00', 'net_amount' => '250.00', 'description' => 'Synthetic']);
        $this->mock(BexioInvoiceImportService::class, fn ($mock) => $mock->shouldReceive('assertWritable')->andReturnNull());
        $this->mock(InvoiceTaxService::class, fn ($mock) => $mock->shouldReceive('summary')->andReturn([
            'unrounded_cents' => 25000, 'rounding_cents' => 0, 'total_cents' => 25000]));
        $service = app(BexioDispatchTrialService::class);
        $snapshot = new \ReflectionMethod($service, 'snapshot');
        $before = $snapshot->invoke($service, $this->actor, $this->tenant, 'invoice', 99, false);
        $this->table('bexio_dispatch_trials')->insert(['id' => 1, 'tenant_id' => 1, 'actor_id' => 1, 'object_type' => 'invoice',
            'object_id' => 99, 'fingerprint' => $before['fingerprint'], 'state' => 'ready', 'created_at' => now()->toDateTimeString()]);
        $this->table('canonical_contacts')->where('id', 20)->update(['email' => 'changed@example.invalid', 'revision' => 2]);
        $after = $snapshot->invoke($service, $this->actor, $this->tenant, 'invoice', 99, false);
        $this->assertSame($before['_request'], $after['_request']);
        $this->assertSame(91, $after['_request']['payload']['contact_id']);
        $this->assertNotSame($before['fingerprint'], $after['fingerprint']);
        $error = $this->reject(fn () => $service->validatedRequest($this->actor, $this->tenant, 1), HttpException::class);
        $this->assertSame(409, $error->getStatusCode());
        $this->table('member_representatives')->where('id', 10)->update(['state' => 'revoked', 'revision' => 2]);
        $this->reject(fn () => $snapshot->invoke($service, $this->actor, $this->tenant, 'invoice', 99, false));
        $this->assertSame(987, $this->table('invoices')->where('id', 1)->value('bexio_invoice_id'));
        $this->assertSame('250.00', $this->table('invoices')->where('id', 1)->value('net_amount'));
        $this->assertSame(0, $this->table('sync_work_items')->count());
    }

    public function test_missing_member_contact_and_pending_sync_are_not_bypassed_by_canonical_email(): void
    {
        $this->member->forceFill(['bexio_contact_id' => null])->save();
        $this->reject(fn () => $this->billing->resolve($this->member));
        $this->member->forceFill(['bexio_contact_id' => 91])->save();
        $this->sync->remember($this->actor, $this->tenant, $this->member, null);
        $this->reject(fn () => $this->billing->resolve($this->member));
        $this->assertSame(91, (int) $this->member->fresh()->bexio_contact_id);
    }

    public function test_billing_nomination_does_not_implicitly_redirect_campaigns_or_create_marketing_work(): void
    {
        $campaigns = app(MemberCampaignService::class);
        $this->assertSame('nominee@example.invalid', $this->billing->identity($this->member)['email']);
        $this->assertSame('legacy@example.invalid', $campaigns->email($this->member));
        $this->table('canonical_contacts')->where('id', 20)->update(['email' => 'changed@example.invalid', 'revision' => 2]);
        $this->sync->rememberRecipient($this->actor, $this->tenant, 10);
        $this->assertSame('changed@example.invalid', $this->billing->identity($this->member)['email']);
        $this->assertSame('legacy@example.invalid', $campaigns->email($this->member));
        $this->assertSame('member_contact', $this->table('sync_work_items')->sole()->operation);
        $this->assertSame(1, $this->table('sync_work_items')->count());
    }

    public function test_adapter_rejections_use_the_parent_de_en_catalogues(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $key = 'billing_recipients.provider_contact_mapping_forbidden';
            $this->assertNotSame($key, trans($key));
            $error = $this->reject(fn () => $this->billing->save($this->actor, $this->tenant, 1,
                ['version' => $this->billing->version($this->member), 'contact_id' => 12345, 'confirmed' => true]));
            $this->assertSame(trans($key), $error->errors()['contact_id'][0]);
            $this->table('members')->where('id', 1)->update(['billing_recipient_mode' => 'legacy']);
            $legacy = $this->reject(fn () => $this->billing->identity($this->member));
            $this->assertSame(trans('billing_recipients.migration_required'), $legacy->errors()['contact_id'][0]);
            $this->table('members')->where('id', 1)->update(['billing_recipient_mode' => 'representative']);
        }
    }

    public function test_archived_and_wrong_tenant_members_fail_before_provider_access(): void
    {
        $this->member->forceFill(['tenant_id' => 2])->syncOriginalAttribute('tenant_id');
        config(['clubunio-representatives.tenant_ids' => [1, 2]]);
        $this->reject(fn () => $this->billing->identity($this->member), ModelNotFoundException::class);
        $this->reject(fn () => $this->payload->build($this->tenant, $this->member), \RuntimeException::class);
        $this->member->forceFill(['tenant_id' => 1]);
        $this->table('members')->where('id', 1)->update(['archived_at' => '2026-11-30 12:00:00']);
        $this->reject(fn () => $this->billing->identity($this->member), ModelNotFoundException::class);
        $this->reject(fn () => $this->payload->build($this->tenant, $this->member), \RuntimeException::class);
    }

    private function activationLedger(string $state = 'migrated', ?int $selected = 10): void
    {
        require_once dirname(__DIR__, 2).'/deploy/check-representative-billing-activation.php';
        $this->db->statement('CREATE TABLE clubora.representative_billing_migrations(id INTEGER PRIMARY KEY,tenant_id INTEGER,member_id INTEGER,state TEXT,selected_representative_id INTEGER)');
        $this->table('representative_billing_migrations')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 1,
            'state' => $state, 'selected_representative_id' => $selected]);
    }

    public function test_activation_smoke_reads_all_active_rows_without_pii_or_side_effects(): void
    {
        $this->activationLedger();
        $this->table('members')->insert(['id' => 2, 'tenant_id' => 1, 'billing_recipient_mode' => 'legacy']);
        $this->table('representative_billing_migrations')->insert(['id' => 2, 'tenant_id' => 1, 'member_id' => 2,
            'state' => 'review', 'selected_representative_id' => null]);
        $this->table('members')->insert(['id' => 3, 'tenant_id' => 2, 'billing_recipient_mode' => 'legacy']);
        $this->table('bexio_contact_operations')->insert(['tenant_id' => 1, 'member_id' => 1, 'state' => 'uncertain']);
        $this->db->beforeExecuting(function ($sql): void {
            $this->assertMatchesRegularExpression('/^select /i', $sql);
        });
        $report = \ClubUnioBillingActivationSmoke::inspect($this->db, 1);
        $this->assertTrue($report['checks_passed']);
        $this->assertSame(2, $report['counts']['active_members']);
        $this->assertSame(1, $report['counts']['canonical_valid']);
        $this->assertSame(1, $report['counts']['legacy_blocked']);
        $this->assertSame(1, $report['counts']['review_blocked']);
        $this->assertSame(1, $report['contact_operations']['uncertain']);
        $this->assertFalse($report['external_delivery_approved']);
        $this->assertFalse($report['remote_contact_checked']);
        $this->assertStringNotContainsString('example.invalid', json_encode($report));
        $this->assertStringNotContainsString('Guardian', json_encode($report));
        $this->assertSame(0, $this->table('sync_work_items')->count());
    }

    public function test_activation_smoke_rejects_incomplete_apply_and_ledger_mismatch(): void
    {
        $this->activationLedger('migrated', 123);
        $this->table('members')->insert(['id' => 2, 'tenant_id' => 1, 'billing_recipient_mode' => 'legacy']);
        $report = \ClubUnioBillingActivationSmoke::inspect($this->db, 1);
        $this->assertFalse($report['checks_passed']);
        $this->assertSame(1, $report['counts']['ledger_mismatch']);
        $this->assertSame(1, $report['counts']['legacy_without_review']);
        $this->assertSame(2, $report['counts']['failures']);
    }

    public function test_activation_smoke_rejects_fresh_revocation_and_duplicate_ledger(): void
    {
        $this->activationLedger();
        $this->table('member_representatives')->where('id', 10)->update(['state' => 'revoked']);
        $report = \ClubUnioBillingActivationSmoke::inspect($this->db, 1);
        $this->assertFalse($report['checks_passed']);
        $this->assertSame(1, $report['counts']['invalid_canonical']);
        $this->table('representative_billing_migrations')->insert(['id' => 2, 'tenant_id' => 1, 'member_id' => 1,
            'state' => 'review', 'selected_representative_id' => null]);
        $this->reject(fn () => \ClubUnioBillingActivationSmoke::inspect($this->db, 1), \LogicException::class);
    }

    public function test_activation_smoke_distinguishes_manually_resolved_review_from_legacy(): void
    {
        $this->activationLedger('review', null);
        $report = \ClubUnioBillingActivationSmoke::inspect($this->db, 1);
        $this->assertTrue($report['checks_passed']);
        $this->assertSame(1, $report['counts']['review_manually_resolved']);
        $this->assertSame(0, $report['counts']['review_blocked']);
        $this->table('representative_billing_migrations')->where('id', 1)->update(['tenant_id' => 2]);
        $this->reject(fn () => \ClubUnioBillingActivationSmoke::inspect($this->db, 1), \LogicException::class);
    }

    public function test_activation_smoke_fails_closed_without_ledger_schema_or_canonical_gate(): void
    {
        require_once dirname(__DIR__, 2).'/deploy/check-representative-billing-activation.php';
        $this->reject(fn () => \ClubUnioBillingActivationSmoke::inspect($this->db, 1), QueryException::class);
        config(['clubunio-representatives.enabled' => false]);
        $this->reject(fn () => \ClubUnioBillingActivationSmoke::inspect($this->db, 1), \LogicException::class);
    }

    public function test_flag_toggle_and_identity_checks_do_not_enqueue_or_prove_remote_sync(): void
    {
        config(['clubunio-representatives.enabled' => false]);
        $this->assertSame('legacy@example.invalid', $this->billing->identity($this->member)['email']);
        config(['clubunio-representatives.enabled' => true]);
        $this->assertSame('nominee@example.invalid', $this->billing->identity($this->member)['email']);
        $this->assertArrayHasKey('billing_recipient_version', $this->billing->invoiceSnapshot($this->member));
        $this->assertSame(91, $this->billing->resolve($this->member));
        $this->assertSame(0, $this->table('sync_work_items')->count());
        $this->assertSame(0, $this->table('bexio_contact_operations')->count());
    }

    public function test_standalone_smoke_outbound_guard_does_not_require_phpunit_assertion_methods(): void
    {
        require_once dirname(__DIR__, 2).'/deploy/check-representative-billing-activation.php';
        Notification::fake();
        \ClubUnioBillingActivationSmoke::assertNoOutgoing();
        Queue::push(new \stdClass);
        $this->reject(fn () => \ClubUnioBillingActivationSmoke::assertNoOutgoing(), \LogicException::class);
        Queue::fake();
        \ClubUnioBillingActivationSmoke::assertNoOutgoing();
    }
}
