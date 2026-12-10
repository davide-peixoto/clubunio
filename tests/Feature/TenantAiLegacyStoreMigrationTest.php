<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{TenantAiConfiguration, TenantAiKnowledge, TenantAiLegacyStoreMigration};
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TenantAiLegacyStoreMigrationTest extends TestCase
{
    private const KEY = 'sk-synthetic_legacy_store_key';
    private Account $actor;
    private Tenant $tenant;
    private array $providerOverrides = [];
    private ?\Closure $duringProvider = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-tenant-ai.enabled' => true]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id INTEGER PRIMARY KEY, active INTEGER DEFAULT 1, api_only INTEGER DEFAULT 0)',
            'tenants (id INTEGER PRIMARY KEY, slug TEXT, name TEXT)',
            'tenant_accounts (tenant_id INTEGER, account_id INTEGER, role TEXT)',
            'tenant_ai_connections (tenant_id INTEGER PRIMARY KEY, mode TEXT, project_id TEXT, encrypted_key TEXT, key_hash TEXT, enabled INTEGER, privacy_reviewed INTEGER, monthly_limit_microusd INTEGER, verified_fingerprint TEXT, revision INTEGER)',
            'tenant_ai_stores (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, name TEXT, purpose TEXT, remote_id TEXT UNIQUE, state TEXT, usage_bytes INTEGER)',
            'tenant_ai_documents (id INTEGER PRIMARY KEY, tenant_id INTEGER, store_id INTEGER, state TEXT)',
            'tenant_ai_events (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, actor_id INTEGER, action TEXT, object_id INTEGER)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.accounts')->insert(['id' => 1]);
        $db->table('clubora.tenants')->insert(['id' => 41, 'slug' => 'synthetic', 'name' => 'Synthetic']);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 41, 'account_id' => 1, 'role' => 'admin']);
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id' => 41, 'mode' => 'own', 'project_id' => 'proj_synthetic',
            'encrypted_key' => Crypt::encryptString(self::KEY), 'key_hash' => hash('sha256', self::KEY), 'enabled' => true,
            'privacy_reviewed' => true, 'monthly_limit_microusd' => 30000000,
            'verified_fingerprint' => hash('sha256', 'proj_synthetic|'.hash('sha256', self::KEY)), 'revision' => 5]);
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(41);
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/vector_stores/vs_synthetic' => function () {
            if ($this->duringProvider) ($this->duringProvider)();
            return Http::response(array_replace([
            'id' => 'vs_synthetic', 'status' => 'completed', 'usage_bytes' => 1998934,
            'file_counts' => ['total' => 293, 'completed' => 293, 'in_progress' => 0, 'failed' => 0, 'cancelled' => 0],
            'metadata' => [],
            ], $this->providerOverrides));
        }]);
        $this->provider();
    }

    private function provider(array $replace = []): void
    {
        $this->providerOverrides = $replace;
    }

    private function input(array $replace = []): array
    {
        return array_replace(['remote_id' => 'vs_synthetic', 'source_key_sha256' => hash('sha256', self::KEY),
            'expected_completed_files' => 293, 'name' => 'Existing training knowledge', 'purpose' => 'training'], $replace);
    }

    private function adopt(array $replace = []): array
    {
        return app(TenantAiLegacyStoreMigration::class)->adopt($this->actor, $this->tenant, $this->input($replace));
    }

    public function test_existing_index_is_adopted_once_without_uploads_or_reindexing(): void
    {
        $first = $this->adopt();
        $again = $this->adopt();
        $this->assertTrue($first['adopted']);
        $this->assertFalse($again['adopted']);
        $this->assertSame($first['store_id'], $again['store_id']);
        $this->assertSame(293, $first['completed_files']);
        $this->assertSame(0, $first['remote_writes']);
        $this->assertSame(0, $first['reindexed_files']);
        $this->assertSame(1, app(TenantAiConfiguration::class)->table('stores')->count());
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('documents')->count());
        $this->assertSame(1, app(TenantAiConfiguration::class)->table('events')->count());
        $this->assertSame(6, app(TenantAiConfiguration::class)->summary($this->tenant)['revision']);
        $this->assertSame(['vs_synthetic'], app(TenantAiKnowledge::class)->trainingStores($this->tenant));
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
        Http::assertSent(fn ($request) => $request->hasHeader('OpenAI-Project', 'proj_synthetic'));
    }

    public function test_wrong_source_key_is_rejected_before_provider_access(): void
    {
        try { $this->adopt(['source_key_sha256' => str_repeat('a', 64)]); $this->fail('Wrong source accepted'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        Http::assertNothingSent();
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('stores')->count());
    }

    public function test_changed_index_or_foreign_scope_does_not_create_a_binding(): void
    {
        foreach ([['expected_completed_files' => 294], ['foreign' => true]] as $case) {
            if (isset($case['foreign'])) $this->provider(['metadata' => ['clubunio_scope' => 'other-tenant-scope']]);
            try { $this->adopt(isset($case['foreign']) ? [] : $case); $this->fail('Unsafe store accepted'); }
            catch (HttpException $e) { $this->assertSame(isset($case['foreign']) ? 403 : 409, $e->getStatusCode()); }
        }
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('stores')->count());
        $this->assertSame(5, app(TenantAiConfiguration::class)->summary($this->tenant)['revision']);
    }

    public function test_transaction_rollback_preserves_connection_and_existing_index(): void
    {
        $db = DB::connection('clubunio');
        $db->beginTransaction();
        $this->adopt();
        $this->assertSame(1, app(TenantAiConfiguration::class)->table('stores')->count());
        $db->rollBack();
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('stores')->count());
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('events')->count());
        $this->assertSame(5, app(TenantAiConfiguration::class)->summary($this->tenant)['revision']);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_non_admin_cannot_adopt_and_archived_binding_is_not_reactivated(): void
    {
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => 'member']);
        try { $this->adopt(); $this->fail('Member accepted'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        Http::assertNothingSent();
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => 'admin']);
        $this->adopt();
        app(TenantAiConfiguration::class)->table('stores')->update(['state' => 'archived']);
        try { $this->adopt(); $this->fail('Archived binding reactivated'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame('archived', app(TenantAiConfiguration::class)->table('stores')->value('state'));
    }

    public function test_another_tenants_existing_binding_cannot_be_taken_over(): void
    {
        app(TenantAiConfiguration::class)->table('stores')->insert(['tenant_id' => 42, 'name' => 'Other tenant',
            'purpose' => 'training', 'remote_id' => 'vs_synthetic', 'state' => 'ready', 'usage_bytes' => 12]);
        try { $this->adopt(); $this->fail('Foreign binding accepted'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame(42, app(TenantAiConfiguration::class)->table('stores')->value('tenant_id'));
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('events')->count());
    }

    public function test_connection_change_during_provider_validation_aborts_adoption(): void
    {
        $this->duringProvider = fn () => app(TenantAiConfiguration::class)->table()->where('tenant_id', 41)->increment('revision');
        try { $this->adopt(); $this->fail('Stale connection accepted'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('stores')->count());
        $this->assertSame(0, app(TenantAiConfiguration::class)->table('events')->count());
        $this->assertSame(6, app(TenantAiConfiguration::class)->summary($this->tenant)['revision']);
    }
}
