<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, CanonicalContact, Member, MemberRepresentative, MemberStatus, Tenant};
use App\ClubUnio\Services\{BackofficeReadContext, BillingReviewRemediationService, ImpersonationService, ModulePermissionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BillingReviewRemediationTest extends TestCase
{
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private BillingReviewRemediationService $service;
    private const STATUS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'database.default' => 'clubunio',
            'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'cache.default' => 'array', 'session.driver' => 'array',
            'clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [1]]);
        DB::purge('clubunio'); $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,slug text);
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active integer,api_only integer,display_name text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,access_profile_id integer,portal_enabled integer DEFAULT 1,PRIMARY KEY(tenant_id,account_id));
CREATE TABLE clubora.account_roles(code text PRIMARY KEY,active integer);
CREATE TABLE clubora.access_profiles(id integer PRIMARY KEY,tenant_id integer,name text,active integer,permissions text);
CREATE TABLE clubora.member_statuses(id integer PRIMARY KEY,tenant_id integer,legacy_id integer,code text,name text,active integer,ends_membership integer,restores_membership integer,sort_order integer,created_at text,updated_at text);
CREATE TABLE clubora.members(id integer PRIMARY KEY,tenant_id integer,legacy_id integer,member_number integer,first_name text,last_name text,company text,birth_date text,email text,status_id integer,
 exit_date text,archived_at text,billing_recipient_id integer,billing_recipient_mode text DEFAULT 'legacy',billing_representative_id integer,
 billing_recipient_revision integer DEFAULT 1,mother_name text,mother_email text,father_name text,father_email text,bexio_contact_id text,billing_bexio_contact_id text,created_at text,updated_at text);
CREATE TABLE clubora.billing_recipients(id integer PRIMARY KEY,tenant_id integer,name text,active integer,email_field text,created_at text,updated_at text);
CREATE TABLE clubora.representative_billing_migrations(id integer PRIMARY KEY,tenant_id integer,member_id integer,source_hash text,state text,reason text,
 selected_representative_id integer,actor_id integer,revision integer,created_at text,updated_at text,UNIQUE(tenant_id,member_id));
CREATE TABLE clubora.object_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text,created_at text);
CREATE TABLE clubora.canonical_contacts(id integer PRIMARY KEY,tenant_id integer,name text,email text,login_email text,revision integer);
CREATE TABLE clubora.member_representatives(id integer PRIMARY KEY,tenant_id integer,member_id integer,contact_id integer,login_enabled integer,right_view integer,right_schedule integer,right_billing integer,revision integer);
CREATE TABLE clubora.account_member_links(id integer PRIMARY KEY,tenant_id integer,member_id integer,account_id integer,kind text,state text,revision integer);
CREATE TABLE clubora.invoices(id integer PRIMARY KEY,tenant_id integer,member_id integer,snapshot text,bexio_invoice_id text);
CREATE TABLE clubora.invoice_lines(id integer PRIMARY KEY,tenant_id integer,invoice_id integer,description text,amount text);
CREATE TABLE clubora.sync_work(id integer PRIMARY KEY,tenant_id integer,payload text);
CREATE TABLE clubora.bexio_contact_sync_jobs(id integer PRIMARY KEY,tenant_id integer,member_id integer,payload text);
SQL);
        $this->db->table('clubora.tenants')->insert([['id' => 1, 'slug' => 'synthetic', 'name' => 'Synthetic club'], ['id' => 2, 'slug' => 'foreign', 'name' => 'Foreign club']]);
        foreach ([1 => 'office', 2 => 'admin', 3 => 'trainer', 4 => 'profile', 5 => 'member', 6 => 'technical_lead', 7 => 'office', 8 => 'office', 9 => 'office'] as $id => $role) {
            $this->db->table('clubora.accounts')->insert(['id' => $id, 'active' => $id !== 8, 'api_only' => $id === 9, 'display_name' => 'Synthetic actor '.$id]);
            $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => $id === 7 ? 2 : 1, 'account_id' => $id, 'role' => $role, 'access_profile_id' => $id === 4 ? 1 : null]);
        }
        $this->db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => 1]);
        $this->db->table('clubora.access_profiles')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'Broad profile is not office', 'active' => 1,
            'permissions' => json_encode(['members.view', 'members.update', 'catalogs.view', 'catalogs.update'], JSON_THROW_ON_ERROR)]);
        foreach ([1 => 'Active', 4 => 'Verstorben', 5 => 'Verstorben', 6 => 'Exited'] as $id => $name) {
            $this->db->table('clubora.member_statuses')->insert(['id' => $id, 'tenant_id' => 1, 'legacy_id' => $id,
                'code' => 'legacy_'.$id, 'name' => $name, 'active' => 1, 'ends_membership' => $id === 6, 'restores_membership' => 0,
                'sort_order' => $id, 'created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-02 10:00:00']);
        }
        $this->db->table('clubora.member_statuses')->insert(['id' => 24, 'tenant_id' => 2, 'legacy_id' => 4, 'code' => 'legacy_4', 'name' => 'Verstorben', 'active' => 1, 'ends_membership' => 0, 'restores_membership' => 0]);
        foreach ([1 => 'email', 2 => 'mother_email', 3 => 'email', 4 => 'email'] as $id => $field) {
            $this->db->table('clubora.billing_recipients')->insert(['id' => $id, 'tenant_id' => $id === 4 ? 2 : 1,
                'name' => 'Labels are not authority', 'active' => $id !== 3, 'email_field' => $field]);
        }
        $this->db->table('clubora.canonical_contacts')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'Private contact', 'email' => 'contact@example.invalid', 'login_email' => 'login@example.invalid', 'revision' => 3]);
        $this->db->table('clubora.member_representatives')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 900, 'contact_id' => 1, 'login_enabled' => 1, 'right_view' => 1, 'right_schedule' => 1, 'right_billing' => 1, 'revision' => 7]);
        $this->db->table('clubora.account_member_links')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 900, 'account_id' => 3, 'kind' => 'parent', 'state' => 'approved', 'revision' => 9]);
        $this->db->table('clubora.invoices')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 900, 'snapshot' => 'Private historical invoice', 'bexio_invoice_id' => 'immutable-provider-id']);
        $this->db->table('clubora.invoice_lines')->insert(['id' => 1, 'tenant_id' => 1, 'invoice_id' => 1, 'description' => 'Private historical line', 'amount' => '125.00']);
        $this->db->table('clubora.sync_work')->insert(['id' => 1, 'tenant_id' => 1, 'payload' => 'Existing private queued work']);
        $this->db->table('clubora.bexio_contact_sync_jobs')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 900, 'payload' => 'Existing private contact job']);
        $this->tenant = Tenant::findOrFail(1); $this->actor = Account::findOrFail(1);
        $this->service = app(BillingReviewRemediationService::class);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function company(int $id = 100, array $changes = [], ?array $ledgerChanges = []): int
    {
        $this->db->table('clubora.members')->insert(array_replace(['id' => $id, 'tenant_id' => 1, 'legacy_id' => $id, 'member_number' => $id,
            'first_name' => 'Private first', 'last_name' => 'Private last', 'company' => 'Private company '.$id.' AG',
            'birth_date' => null, 'email' => 'private.'.$id.'@example.invalid', 'status_id' => 1, 'exit_date' => null, 'archived_at' => null,
            'billing_recipient_id' => 1, 'billing_recipient_mode' => 'legacy', 'billing_representative_id' => null, 'billing_recipient_revision' => 7,
            'mother_name' => 'Private mother', 'mother_email' => 'mother@example.invalid', 'father_name' => 'Private father', 'father_email' => 'father@example.invalid',
            'bexio_contact_id' => 'private-member-provider', 'billing_bexio_contact_id' => 'private-billing-provider',
            'created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-02 10:00:00'], $changes));
        if ($ledgerChanges !== null) $this->db->table('clubora.representative_billing_migrations')->insert(array_replace([
            'tenant_id' => $changes['tenant_id'] ?? 1, 'member_id' => $id, 'source_hash' => hash('sha256', 'immutable original ledger '.$id),
            'state' => 'review', 'reason' => 'invalid_birth_date', 'selected_representative_id' => null, 'actor_id' => 1,
            'revision' => 3, 'created_at' => '2026-11-29 10:00:00', 'updated_at' => '2026-11-29 10:00:00'], $ledgerChanges));
        return $id;
    }
    private function table(string $table): array
    {
        $query = $this->db->table('clubora.'.$table);
        $query = $table === 'tenant_accounts' ? $query->orderBy('tenant_id')->orderBy('account_id') : $query->orderBy('id');
        return $query->get()->map(fn ($row) => (array) $row)->all();
    }
    private function snapshot(): array
    {
        $tables = ['tenants', 'accounts', 'tenant_accounts', 'account_roles', 'access_profiles', 'members', 'member_statuses', 'billing_recipients',
            'representative_billing_migrations', 'object_changes', 'canonical_contacts', 'member_representatives', 'account_member_links',
            'invoices', 'invoice_lines', 'sync_work', 'bexio_contact_sync_jobs'];
        $state = [];
        foreach ($tables as $table) {
            $state[$table] = $table === 'account_roles' ? $this->db->table('clubora.'.$table)->orderBy('code')->get()->map(fn ($row) => (array) $row)->all() : $this->table($table);
        }
        return $state;
    }
    private function preview(array $ids = []): array { return $this->service->preview($this->actor, $this->tenant, self::STATUS, $ids); }
    private function apply(array $ids, string $hash): array { return $this->service->apply($this->actor, $this->tenant, self::STATUS, $ids, $hash); }
    private function noDelivery(): void
    {
        Http::assertNothingSent(); Mail::assertNothingSent(); Mail::assertNothingQueued(); Notification::assertNothingSent(); Queue::assertNothingPushed();
    }
    private function rejects(callable $operation, string $exception = ValidationException::class, ?int $status = null): void
    {
        try { $operation(); self::fail('Unsafe remediation was accepted'); }
        catch (\Throwable $error) {
            self::assertInstanceOf($exception, $error);
            if ($status !== null) self::assertSame($status, $error->getStatusCode());
        }
    }

    public function test_preview_is_read_only_and_explicit_scope_does_not_infer_other_companies(): void
    {
        $this->company(100); $this->company(101);
        $before = $this->snapshot();
        $plan = $this->preview([100]);
        self::assertSame([100], $plan['company_ids']);
        self::assertSame([['member_id' => 100, 'action' => 'nominate_self']], $plan['rows']);
        self::assertSame(1, $plan['company_changes']);
        foreach (['Private company', '@example.invalid', 'Private first', 'Private last', 'private-member-provider'] as $pii) {
            self::assertStringNotContainsString($pii, json_encode($plan, JSON_THROW_ON_ERROR));
        }
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $plan['plan_hash']);
        self::assertSame($plan['plan_hash'], $this->preview([100])['plan_hash']);
        self::assertSame($before, $this->snapshot());
        $this->apply([100], $plan['plan_hash']);
        self::assertSame('self', $this->db->table('clubora.members')->where('id', 100)->value('billing_recipient_mode'));
        self::assertSame('legacy', $this->db->table('clubora.members')->where('id', 101)->value('billing_recipient_mode'));
        $this->noDelivery();
    }

    public function test_exact_32_approved_companies_change_only_billing_nomination_and_status_flag(): void
    {
        $ids = range(100, 131);
        foreach ($ids as $id) $this->company($id);
        $this->company(132); $this->company(900, ['company' => null, 'birth_date' => '2010-01-01']);
        $before = $this->snapshot(); $plan = $this->preview($ids);
        foreach ([Member::class, MemberStatus::class, CanonicalContact::class, MemberRepresentative::class] as $model) {
            $model::saving(fn () => throw new \LogicException('Remediation must not trigger generic model workflows'));
        }
        $result = $this->apply($ids, $plan['plan_hash']);
        self::assertSame(1, $result['status_changed']); self::assertSame(32, $result['companies_changed']);
        self::assertFalse($result['ledger_rewritten']); self::assertFalse($result['external_work_created']);
        $after = $this->snapshot();
        foreach ($after['members'] as $offset => $row) {
            $expected = $before['members'][$offset];
            if (in_array($row['id'], $ids, true)) {
                $expected['billing_recipient_mode'] = 'self'; $expected['billing_representative_id'] = null;
                $expected['billing_recipient_revision']++;
            }
            self::assertSame($expected, $row);
        }
        foreach ($after['member_statuses'] as $offset => $row) {
            $expected = $before['member_statuses'][$offset];
            if ($row['id'] === self::STATUS) {
                $expected['ends_membership'] = 1;
                $expected['updated_at'] = now()->toDateTimeString();
            }
            self::assertSame($expected, $row);
        }
        foreach ($before as $table => $rows) {
            if (! in_array($table, ['members', 'member_statuses', 'object_changes'], true)) self::assertSame($rows, $after[$table], $table);
        }
        self::assertNotEmpty($after['object_changes']);
        self::assertCount(33, $after['object_changes']);
        foreach ($after['object_changes'] as $entry) {
            self::assertSame(1, $entry['tenant_id']); self::assertSame(1, $entry['actor_id']);
            $beforeMetadata = json_decode($entry['before_value'], true, flags: JSON_THROW_ON_ERROR);
            $afterMetadata = json_decode($entry['after_value'], true, flags: JSON_THROW_ON_ERROR);
            $fields = $entry['object_type'] === 'member_statuses' ? ['ends_membership']
                : ['billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision'];
            self::assertSame([], array_diff(array_keys($beforeMetadata), $fields));
            self::assertSame([], array_diff(array_keys($afterMetadata), [...$fields, 'operation', 'plan_hash']));
            self::assertSame($plan['plan_hash'], $afterMetadata['plan_hash']);
        }
        $audit = json_encode($after['object_changes'], JSON_THROW_ON_ERROR);
        foreach (['Private company', 'Private first', 'Private last', '@example.invalid', 'Private mother', 'private-member-provider', 'private-billing-provider', 'birth_date', 'email'] as $pii) {
            self::assertStringNotContainsString($pii, $audit);
        }
        $fresh = $this->preview($ids);
        self::assertSame(0, $fresh['company_changes']); self::assertFalse($fresh['status_change_needed']);
        $afterFirst = $this->snapshot();
        $again = $this->apply($ids, $fresh['plan_hash']);
        self::assertSame(0, $again['status_changed']); self::assertSame(0, $again['companies_changed']);
        self::assertSame($afterFirst, $this->snapshot());
        $this->noDelivery();
    }

    public static function invalidIds(): array
    {
        return ['over bound' => [range(1, 101)], 'duplicate' => [[100, 100]], 'zero' => [[0]], 'negative' => [[-1]],
            'numeric string' => [['100']], 'float' => [[100.0]], 'boolean' => [[true]], 'nested' => [[[100]]]];
    }

    #[DataProvider('invalidIds')]
    public function test_explicit_company_scope_rejects_invalid_or_duplicate_ids_without_writes(array $ids): void
    {
        $this->company(); $before = $this->snapshot();
        $this->rejects(fn () => $this->preview($ids));
        $this->rejects(fn () => $this->apply($ids, str_repeat('a', 64)));
        self::assertSame($before, $this->snapshot()); $this->noDelivery();
    }

    public function test_upper_bound_of_100_is_accepted_and_order_has_no_authority(): void
    {
        $ids = range(100, 199);
        foreach ($ids as $id) $this->company($id);
        $before = $this->snapshot(); $plan = $this->preview(array_reverse($ids));
        self::assertSame($ids, $plan['company_ids']); self::assertSame(100, $plan['company_changes']);
        self::assertSame($plan['plan_hash'], $this->preview($ids)['plan_hash']);
        self::assertSame($before, $this->snapshot());
    }

    public static function invalidStatus(): array
    {
        return ['legacy identity' => [['legacy_id' => 5]], 'code' => [['code' => 'other']], 'name' => [['name' => 'Other status']],
            'inactive' => [['active' => 0]], 'restores membership' => [['restores_membership' => 1]]];
    }

    #[DataProvider('invalidStatus')]
    public function test_deceased_status_identity_is_exact_and_flags_are_not_guessed(array $change): void
    {
        $this->db->table('clubora.member_statuses')->where('id', self::STATUS)->update($change);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->preview());
        self::assertSame($before, $this->snapshot());
    }

    public function test_foreign_or_missing_status_and_company_ids_fail_closed_without_inferred_substitutes(): void
    {
        $this->company(100); $this->company(101, ['tenant_id' => 2]); $before = $this->snapshot();
        foreach ([0, -1, 5, 24, 999] as $status) $this->rejects(fn () => $this->service->preview($this->actor, $this->tenant, $status, []));
        foreach ([[101], [999], [100, 101]] as $ids) $this->rejects(fn () => $this->preview($ids));
        self::assertSame($before, $this->snapshot());
    }

    public static function invalidCompanies(): array
    {
        return [
            'person not company' => [['company' => null], []], 'blank company' => [['company' => '   '], []],
            'too long company' => [['company' => str_repeat('x', 256)], []], 'control character' => [['company' => "Company\nName"], []],
            'known birthday' => [['birth_date' => '1980-01-01'], []], 'blank birthday not null' => [['birth_date' => ''], []],
            'missing own email' => [['email' => null], []], 'invalid own email' => [['email' => 'invalid'], []],
            'archived' => [['archived_at' => '2026-01-01'], []], 'past exit' => [['exit_date' => '2026-11-29'], []],
            'exit today' => [['exit_date' => '2026-11-30'], []], 'deceased even before flag correction' => [['status_id' => 4], []],
            'ended membership' => [['status_id' => 6], []], 'missing status' => [['status_id' => null], []],
            'foreign status' => [['status_id' => 24], []], 'parent lookup' => [['billing_recipient_id' => 2], []],
            'inactive lookup' => [['billing_recipient_id' => 3], []], 'foreign lookup' => [['billing_recipient_id' => 4], []],
            'missing lookup' => [['billing_recipient_id' => 999], []], 'no review ledger' => [[], null],
            'wrong ledger state' => [[], ['state' => 'migrated']], 'wrong review reason' => [[], ['reason' => 'ambiguous']],
            'ledger selected representative' => [[], ['selected_representative_id' => 1]],
            'representative mode' => [['billing_recipient_mode' => 'representative', 'billing_representative_id' => 1], []],
            'inconsistent legacy pointer' => [['billing_representative_id' => 1], []],
            'invalid revision' => [['billing_recipient_revision' => 0], []],
        ];
    }

    #[DataProvider('invalidCompanies')]
    public function test_ineligible_requested_company_aborts_the_whole_plan_without_touching_ledger(array $member, ?array $ledger): void
    {
        $this->company(100); $this->company(101, $member, $ledger); $before = $this->snapshot();
        $this->rejects(fn () => $this->preview([100, 101]));
        $this->rejects(fn () => $this->apply([100, 101], str_repeat('a', 64)));
        self::assertSame($before, $this->snapshot()); $this->noDelivery();
    }

    public function test_already_self_is_a_no_change_on_fresh_preview_and_future_exit_is_still_current(): void
    {
        $this->company(100, ['billing_recipient_mode' => 'self', 'exit_date' => '2026-12-01']);
        $this->db->table('clubora.member_statuses')->where('id', self::STATUS)->update(['ends_membership' => 1]);
        $before = $this->snapshot(); $plan = $this->preview([100]);
        self::assertSame(0, $plan['company_changes']); self::assertFalse($plan['status_change_needed']);
        self::assertSame([['member_id' => 100, 'action' => 'already_self']], $plan['rows']);
        $result = $this->apply([100], $plan['plan_hash']);
        self::assertSame(0, $result['companies_changed']); self::assertSame(0, $result['status_changed']);
        self::assertSame($before, $this->snapshot());
    }

    public static function driftSources(): array
    {
        return ['member revision' => ['members', ['billing_recipient_revision' => 8]],
            'member email' => ['members', ['email' => 'changed@example.invalid']],
            'member company' => ['members', ['company' => 'Changed company']],
            'original ledger hash' => ['representative_billing_migrations', ['source_hash' => str_repeat('f', 64)]],
            'original ledger revision' => ['representative_billing_migrations', ['revision' => 4]],
            'lookup metadata' => ['billing_recipients', ['name' => 'Changed lookup metadata']],
            'status metadata' => ['member_statuses', ['sort_order' => 999]]];
    }

    #[DataProvider('driftSources')]
    public function test_stale_plan_rejects_all_writes_before_status_company_or_audit_mutation(string $table, array $change): void
    {
        $this->company(); $plan = $this->preview([100]);
        $query = $this->db->table('clubora.'.$table);
        $query->where($table === 'representative_billing_migrations' ? 'member_id' : 'id',
            in_array($table, ['members', 'representative_billing_migrations'], true) ? 100 : ($table === 'member_statuses' ? self::STATUS : 1))->update($change);
        $before = $this->snapshot();
        $this->db->flushQueryLog(); $this->db->enableQueryLog();
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']));
        $writes = array_filter($this->db->getQueryLog(), fn ($query) => preg_match('/^\s*(?:update|insert|delete|replace)\b/i', $query['query']));
        $this->db->disableQueryLog(); self::assertSame([], array_values($writes));
        self::assertSame($before, $this->snapshot()); $this->noDelivery();
    }

    public function test_plan_hash_is_bound_to_actor_explicit_scope_current_day_and_key(): void
    {
        $this->company(100); $this->company(101); $plan = $this->preview([100]);
        $this->rejects(fn () => $this->service->apply(Account::findOrFail(2), $this->tenant, self::STATUS, [100], $plan['plan_hash']));
        $this->rejects(fn () => $this->apply([100, 101], $plan['plan_hash']));
        $this->travelTo(now()->addDay());
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']));
        $fresh = $this->preview([100]); config(['app.key' => 'changed-synthetic-key']);
        $before = $this->snapshot(); $this->rejects(fn () => $this->apply([100], $fresh['plan_hash']));
        self::assertSame($before, $this->snapshot());
        foreach (['', 'not-a-hash', str_repeat('a', 63), str_repeat('A', 64), str_repeat('z', 64)] as $hash) $this->rejects(fn () => $this->apply([100], $hash));
    }

    public function test_only_fresh_personal_office_or_admin_can_preview_and_apply(): void
    {
        $this->company(); $before = $this->snapshot();
        foreach ([1, 2] as $id) {
            $plan = $this->service->preview(Account::findOrFail($id), $this->tenant, self::STATUS, [100]);
            self::assertSame($id, $plan['actor_id']);
        }
        foreach ([3, 4, 5, 6, 7, 8, 9] as $id) {
            $actor = Account::findOrFail($id);
            $this->rejects(fn () => $this->service->preview($actor, $this->tenant, self::STATUS, [100]), HttpException::class, 403);
            $this->rejects(fn () => $this->service->apply($actor, $this->tenant, self::STATUS, [100], str_repeat('a', 64)), HttpException::class, 403);
        }
        self::assertSame($before, $this->snapshot());
    }

    public function test_stale_render_permission_snapshot_cannot_hide_role_or_account_revocation(): void
    {
        $this->company(); $plan = $this->preview([100]);
        $request = Request::create('/livewire/update', 'POST');
        $snapshot = ['account' => 1, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        $request->attributes->set(BackofficeReadContext::class, $snapshot);
        $request->attributes->set('other', 'preserved'); $this->app->instance('request', $request);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'trainer']);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']), HttpException::class, 403);
        self::assertSame($snapshot, request()->attributes->get(BackofficeReadContext::class));
        self::assertSame('preserved', request()->attributes->get('other')); self::assertSame($before, $this->snapshot());
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'office']);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => 0]);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->preview([100]), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
    }

    public function test_impersonation_is_denied_for_both_attribute_and_session_contexts(): void
    {
        $this->company(); $plan = $this->preview([100]); $before = $this->snapshot();
        request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 1]);
        $this->rejects(fn () => $this->preview([100]), HttpException::class, 403);
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']), HttpException::class, 403);
        request()->attributes->remove('clubunio_impersonation');
        request()->setLaravelSession(session()->driver()); session()->put(ImpersonationService::KEY, 'synthetic');
        $this->rejects(fn () => $this->preview([100]), HttpException::class, 403);
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
    }

    public function test_both_registered_permission_checks_are_required_even_after_valid_office_membership(): void
    {
        $this->company(); $real = app(ModulePermissionService::class);
        $probe = new class($real) {
            public bool $denyMembers = false;
            public bool $denyCatalog = false;
            public array $calls = [];
            public function __construct(private ModulePermissionService $real) {}
            public function authorize(Account $actor, Tenant $tenant, string $module, string $function): void
            {
                $this->calls[] = [$module, $function];
                abort_if($this->denyMembers, 403);
                $this->real->authorize($actor, $tenant, $module, $function);
            }
            public function allowsModel(Account $actor, Tenant $tenant, object|string $model, string $function): bool
            {
                $this->calls[] = [$model, $function];
                return ! $this->denyCatalog && $this->real->allowsModel($actor, $tenant, $model, $function);
            }
        };
        $this->app->instance(ModulePermissionService::class, $probe);
        $plan = $this->preview([100]);
        self::assertContains(['members', 'update'], $probe->calls);
        self::assertContains([MemberStatus::class, 'update'], $probe->calls);
        $before = $this->snapshot();
        $probe->denyCatalog = true;
        $this->rejects(fn () => $this->apply([100], $plan['plan_hash']), HttpException::class, 403);
        $probe->denyCatalog = false; $probe->denyMembers = true;
        $this->rejects(fn () => $this->preview([100]), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
    }

    public function test_new_unrequested_company_does_not_expand_or_invalidate_the_explicit_plan(): void
    {
        $this->company(100); $plan = $this->preview([100]);
        $this->company(101); $this->company(102, ['email' => 'invalid', 'birth_date' => 'unknown']);
        self::assertSame($plan['plan_hash'], $this->preview([100])['plan_hash']);
        $result = $this->apply([100], $plan['plan_hash']);
        self::assertSame(1, $result['companies_changed']);
        self::assertSame(['self', 'legacy', 'legacy'], $this->db->table('clubora.members')->orderBy('id')->pluck('billing_recipient_mode')->all());
    }

    public function test_failure_after_first_mutations_rolls_back_status_companies_and_audit_together(): void
    {
        $this->company(100); $this->company(101); $plan = $this->preview([100, 101]);
        $this->db->unprepared(<<<'SQL'
CREATE TRIGGER clubora.fail_second_company BEFORE UPDATE ON members
WHEN NEW.id=101 AND NEW.billing_recipient_mode='self'
BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END;
SQL);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply([100, 101], $plan['plan_hash']), \Illuminate\Database\QueryException::class);
        self::assertSame($before, $this->snapshot()); $this->noDelivery();
    }

    public function test_company_remediation_requires_existing_canonical_opt_in_and_never_enables_it(): void
    {
        $this->company(); config(['clubunio-representatives.enabled' => false]);
        $before = $this->snapshot(); $this->rejects(fn () => $this->preview([100]));
        self::assertTrue($this->preview([])['status_change_needed']);
        self::assertFalse(config('clubunio-representatives.enabled')); self::assertSame($before, $this->snapshot());
    }

    public function test_empty_company_scope_can_only_correct_the_explicit_deceased_status(): void
    {
        $this->company(); $before = $this->snapshot();
        $this->apply([], $this->preview()['plan_hash']);
        self::assertSame($before['members'], $this->table('members'));
        self::assertSame($before['representative_billing_migrations'], $this->table('representative_billing_migrations'));
        self::assertSame(1, $this->db->table('clubora.member_statuses')->where('id', self::STATUS)->value('ends_membership'));
        self::assertSame(0, $this->db->table('clubora.member_statuses')->where('id', 5)->value('ends_membership'));
        $this->noDelivery();
    }
}
