<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\BexioContactClient;
use App\ClubUnio\Services\BexioContactPayload;
use App\ClubUnio\Services\BexioContactSyncService;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\MemberService;
use App\ClubUnio\Services\SyncWorkService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BexioContactSyncTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private Member $member;

    private BexioContactSyncService $sync;

    private string $connection = 'connection-one';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-bexio-contacts.enabled' => true, 'clubunio-bexio-contacts.allow_writes' => true]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,slug TEXT,name TEXT,accounting_provider TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.accounts(id INTEGER PRIMARY KEY,username TEXT,display_name TEXT,password TEXT,active INTEGER,api_only INTEGER,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.tenant_accounts(tenant_id INTEGER,account_id INTEGER,role TEXT);
CREATE TABLE clubora.tenant_settings(id INTEGER PRIMARY KEY,tenant_id INTEGER,area TEXT,key TEXT,encrypted_value TEXT);
CREATE TABLE clubora.billing_recipients(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,email_field TEXT);
CREATE TABLE clubora.countries(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,code TEXT);
CREATE TABLE clubora.members(id INTEGER PRIMARY KEY,tenant_id INTEGER,legacy_id INTEGER,member_number INTEGER,
 first_name TEXT,last_name TEXT,company TEXT,email TEXT,mother_email TEXT,father_email TEXT,street TEXT,house_number TEXT,
 postal_code TEXT,city TEXT,country_id INTEGER,billing_recipient_id INTEGER,bexio_contact_id INTEGER,archived_at TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.sync_work_items(id INTEGER PRIMARY KEY,tenant_id INTEGER,operation TEXT,object_id INTEGER,deduplication_key TEXT,
 connection_hash TEXT,encrypted_payload TEXT,created_by INTEGER,state TEXT DEFAULT 'pending',revision INTEGER DEFAULT 1,
 attempts INTEGER DEFAULT 0,lease_token TEXT,lease_until TEXT,error_code TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.sync_work_events(id INTEGER PRIMARY KEY,work_item_id INTEGER,actor_id INTEGER,event TEXT,code TEXT,encrypted_note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.bexio_contact_operations(id INTEGER PRIMARY KEY,tenant_id INTEGER,member_id INTEGER,work_item_id INTEGER UNIQUE,
 connection_hash TEXT,projection_hash TEXT,state TEXT DEFAULT 'prepared',remote_id INTEGER,original_contact_id INTEGER,
 payload_encrypted TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
SQL);
        $this->tenant = Tenant::create(['slug' => 'synthetic', 'name' => 'Synthetic Club', 'accounting_provider' => 'bexio']);
        $this->actor = new Account;
        $this->actor->forceFill(['active' => true, 'api_only' => false, 'username' => 'synthetic@example.invalid'])->saveOrFail();
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => $this->tenant->id, 'account_id' => $this->actor->id, 'role' => 'admin']);
        $this->db->table('clubora.tenant_settings')->insert(['tenant_id' => $this->tenant->id, 'area' => 'bexio', 'key' => 'BEXIO_ACTIVE', 'encrypted_value' => Crypt::encryptString('true')]);
        $this->db->table('clubora.billing_recipients')->insert(['id' => 1, 'tenant_id' => $this->tenant->id, 'active' => 1, 'email_field' => 'mother_email']);
        $this->db->table('clubora.countries')->insert(['id' => 1, 'tenant_id' => $this->tenant->id, 'active' => 1, 'code' => 'CH']);
        $this->member = new Member;
        $this->member->forceFill(['tenant_id' => $this->tenant->id, 'legacy_id' => 559, 'member_number' => 559,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'mother_email' => 'guardian@example.invalid',
            'country_id' => 1, 'billing_recipient_id' => 1])->save();
        $this->mock(BexioSandboxFixtureService::class, fn ($mock) => $mock->shouldReceive('optionalConnectionHash')->andReturnUsing(fn () => $this->connection));
        $this->mock(BexioContactPayload::class, fn ($mock) => $mock->shouldReceive('build')->andReturnUsing(fn ($tenant, $member) => [
            'nr' => '559', 'contact_type_id' => 2, 'name_1' => $member->last_name,
            'name_2' => $member->first_name, 'mail' => $member->mother_email]));
        $this->sync = app(BexioContactSyncService::class);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function remember(): int
    {
        return $this->sync->remember($this->actor, $this->tenant, $this->member->fresh(), null);
    }

    private function processWork(int $id): bool
    {
        return app(SyncWorkService::class)->runContact($this->actor, $this->tenant, $id);
    }

    public function test_member_save_records_encrypted_work_without_provider_request_and_rolls_back_atomically(): void
    {
        $this->db->beginTransaction();
        $id = $this->remember();
        $row = app(SyncWorkService::class)->table()->find($id);
        $this->assertSame('member_contact', $row->operation);
        $this->assertStringNotContainsString('guardian@example.invalid', $row->encrypted_payload);
        $this->assertArrayHasKey('projection', json_decode(Crypt::decryptString($row->encrypted_payload), true));
        $this->db->rollBack();
        $this->assertSame(0, app(SyncWorkService::class)->table()->count());
        $this->assertSame(0, $this->db->table('clubora.sync_work_events')->count());
        Http::assertNothingSent();
    }

    public function test_real_member_service_enqueues_create_and_mutation_in_same_transaction(): void
    {
        $columns = $this->db->getSchemaBuilder()->getColumnListing('clubora.members');
        foreach (MemberService::FIELDS as $field) {
            if (! in_array($field, $columns, true)) {
                $this->db->statement('ALTER TABLE clubora.members ADD COLUMN '.$field.' TEXT');
            }
        }
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.member_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,restores_membership INTEGER,ends_membership INTEGER);
CREATE TABLE clubora.member_types(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER);
CREATE TABLE clubora.object_changes(id INTEGER PRIMARY KEY,tenant_id INTEGER,actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT);
SQL);
        $this->db->table('clubora.member_statuses')->insert(['id' => 1, 'tenant_id' => $this->tenant->id, 'active' => 1, 'restores_membership' => 1, 'ends_membership' => 0]);
        $this->db->table('clubora.member_types')->insert(['id' => 1, 'tenant_id' => $this->tenant->id, 'active' => 1]);
        $service = app(MemberService::class);
        $member = $service->create($this->actor, $this->tenant, ['first_name' => 'New', 'last_name' => 'Synthetic', 'company' => null,
            'status_id' => 1, 'type_id' => 1, 'billing_recipient_id' => 1, 'mother_email' => 'guardian@example.invalid']);
        $this->assertSame(1, app(SyncWorkService::class)->table()->where('object_id', $member->id)->count());
        $service->update($this->actor, $this->tenant, $member->id, ['city' => 'Changed', '_version' => MemberService::version($member->fresh())]);
        $this->assertSame(2, app(SyncWorkService::class)->table()->where('object_id', $member->id)->count());
        $this->db->beginTransaction();
        $current = $member->fresh();
        $service->update($this->actor, $this->tenant, $member->id, ['city' => 'Rolled back', '_version' => MemberService::version($current)]);
        $this->assertSame(3, app(SyncWorkService::class)->table()->where('object_id', $member->id)->count());
        $this->db->rollBack();
        $this->assertSame('Changed', $member->fresh()->city);
        $this->assertSame(2, app(SyncWorkService::class)->table()->where('object_id', $member->id)->count());
        Http::assertNothingSent();
    }

    public function test_reverting_to_an_older_projection_creates_new_work_not_an_old_deduplication_hit(): void
    {
        $first = $this->remember();
        $this->member->forceFill(['city' => 'New city'])->save();
        $second = $this->remember();
        $this->member->forceFill(['city' => null])->save();
        $third = $this->remember();
        $this->assertCount(3, array_unique([$first, $second, $third]));
    }

    public function test_disabled_integration_and_unrelated_edits_do_not_queue(): void
    {
        $this->assertNull($this->sync->remember($this->actor, $this->tenant, $this->member, $this->member->only(MemberService::FIELDS)));
        $this->tenant->forceFill(['accounting_provider' => 'none'])->save();
        $this->assertNull($this->sync->remember($this->actor, $this->tenant, $this->member, null));
    }

    public function test_create_verifies_readback_and_stores_binding_without_touching_member_fields(): void
    {
        $sent = [];
        $this->mock(BexioContactClient::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('findByNumber')->once()->andReturnNull();
            $mock->shouldReceive('create')->once()->andReturnUsing(function ($tenant, $payload) use (&$sent) {
                $sent = $payload;

                return ['id' => 91];
            });
            $mock->shouldReceive('get')->once()->withAnyArgs()->andReturnUsing(function () use (&$sent) {
                return ['id' => 91] + $sent;
            });
        });
        $this->assertTrue($this->processWork($id = $this->remember()));
        $this->assertSame(91, (int) $this->member->fresh()->bexio_contact_id);
        $this->assertSame('succeeded', app(SyncWorkService::class)->table()->find($id)->state);
        $this->assertSame('Synthetic', $this->member->fresh()->first_name);
        $this->assertSame('accepted', $this->sync->operations()->sole()->state);
    }

    public function test_ambiguous_create_is_reconciled_read_only_without_a_second_post(): void
    {
        $sent = [];
        $remote = null;
        $this->mock(BexioContactClient::class, function ($mock) use (&$sent, &$remote) {
            $mock->shouldReceive('findByNumber')->twice()->andReturnUsing(function () use (&$remote) {
                return $remote;
            });
            $mock->shouldReceive('create')->once()->andReturnUsing(function ($tenant, $payload) use (&$sent) {
                $sent = $payload;
                throw new \RuntimeException('Synthetic timeout', 504);
            });
            $mock->shouldNotReceive('update');
        });
        $id = $this->remember();
        try {
            $this->processWork($id);
            $this->fail('Ambiguous POST accepted');
        } catch (\RuntimeException $error) {
            $this->assertSame(504, $error->getCode());
        }
        $this->assertSame('attention', app(SyncWorkService::class)->table()->find($id)->state);
        $remote = ['id' => 91] + $sent;
        $this->assertTrue($this->processWork($id));
        $this->assertSame(91, (int) $this->member->fresh()->bexio_contact_id);
    }

    public function test_update_uses_existing_member_id_and_preserves_unowned_remote_fields(): void
    {
        $this->member->forceFill(['bexio_contact_id' => 91])->save();
        $sent = [];
        $old = ['id' => 91, 'nr' => '000559', 'remarks' => 'Keep note', 'contact_group_ids' => '7', 'mail' => 'old@example.invalid'];
        $this->mock(BexioContactClient::class, function ($mock) use ($old, &$sent) {
            $mock->shouldReceive('get')->twice()->andReturnUsing(function () use (&$sent, $old) {
                return $sent ? ['id' => 91] + $sent : $old;
            });
            $mock->shouldReceive('update')->once()->andReturnUsing(function ($tenant, $id, $payload) use (&$sent) {
                $sent = $payload;

                return ['id' => 91];
            });
            $mock->shouldNotReceive('create');
        });
        $this->assertTrue($this->processWork($this->remember()));
        $this->assertSame('guardian@example.invalid', $sent['mail']);
        $this->assertSame('Keep note', $sent['remarks']);
        $this->assertSame('7', $sent['contact_group_ids']);
    }

    public function test_replaced_connection_stops_before_provider_and_is_visible_as_attention(): void
    {
        $id = $this->remember();
        $this->connection = 'different-company';
        $this->mock(BexioContactClient::class, fn ($mock) => $mock->shouldNotReceive('create', 'update', 'get', 'findByNumber'));
        try {
            $this->processWork($id);
            $this->fail('Changed connection accepted');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame('attention', app(SyncWorkService::class)->table()->find($id)->state);
    }

    public function test_stale_pending_projection_is_superseded_before_network(): void
    {
        $id = $this->remember();
        $this->member->forceFill(['city' => 'Current'])->save();
        $this->remember();
        $this->mock(BexioContactClient::class, fn ($mock) => $mock->shouldNotReceive('create', 'get', 'findByNumber'));
        $this->assertTrue($this->processWork($id));
        $this->assertSame(0, $this->sync->operations()->count());
    }

    public function test_pending_contact_blocks_invoice_dispatch_and_cannot_be_manually_skipped(): void
    {
        $id = $this->remember();
        try {
            $this->sync->assertReady($this->member);
            $this->fail('Pending contact was ignored');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('contact_id', $error->errors());
        }
        try {
            app(SyncWorkService::class)->close($this->actor, $this->tenant, $id, 1, 'Synthetic skip');
            $this->fail('Contact work skipped');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame('pending', app(SyncWorkService::class)->table()->find($id)->state);
        Http::assertNothingSent();
    }

    public function test_wrong_member_number_and_revoked_rights_fail_closed(): void
    {
        $this->member->forceFill(['bexio_contact_id' => 91])->save();
        $this->mock(BexioContactClient::class, function ($mock) {
            $mock->shouldReceive('get')->once()->andReturn(['id' => 91, 'nr' => '1710']);
            $mock->shouldNotReceive('create', 'update');
        });
        try {
            $this->processWork($this->remember());
            $this->fail('Foreign member contact used');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->db->table('clubora.tenant_accounts')->where('account_id', $this->actor->id)->delete();
        try {
            $this->processWork($this->remember());
            $this->fail('Revoked rights accepted');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }

    public function test_manual_refresh_replaces_only_unwritten_work_and_preserves_audit(): void
    {
        $old = $this->remember();
        app(SyncWorkService::class)->table()->where('id', $old)->update(['connection_hash' => null, 'state' => 'attention']);
        $new = $this->sync->request($this->actor, $this->tenant, $this->member->id);
        $this->assertNotSame($old, $new);
        $this->assertSame('closed', app(SyncWorkService::class)->table()->find($old)->state);
        $this->assertSame('pending', app(SyncWorkService::class)->table()->find($new)->state);
        $this->assertSame($this->connection, app(SyncWorkService::class)->table()->find($new)->connection_hash);
        $this->assertSame(1, $this->db->table('clubora.sync_work_events')->where('work_item_id', $old)->where('event', 'superseded')->count());
        Http::assertNothingSent();
    }

    public function test_postal_invoice_keeps_member_contact_without_requiring_delivery_email(): void
    {
        $this->member->forceFill(['mother_email' => null, 'bexio_contact_id' => 91])->save();
        $this->assertSame(91, app(BexioBillingRecipientService::class)->resolve($this->member->fresh()));
        Http::assertNothingSent();
    }

    public function test_manual_refresh_cannot_supersede_an_uncertain_post(): void
    {
        $this->mock(BexioContactClient::class, function ($mock) {
            $mock->shouldReceive('findByNumber')->once()->andReturnNull();
            $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException('Synthetic timeout'));
        });
        $id = $this->remember();
        try {
            $this->processWork($id);
            $this->fail('Timeout accepted');
        } catch (\RuntimeException) {
            $this->assertSame('uncertain', $this->sync->operations()->sole()->state);
        }
        try {
            $this->sync->request($this->actor, $this->tenant, $this->member->id);
            $this->fail('Uncertain write superseded');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame(1, app(SyncWorkService::class)->table()->count());
        $this->assertSame('attention', app(SyncWorkService::class)->table()->find($id)->state);
    }
}
