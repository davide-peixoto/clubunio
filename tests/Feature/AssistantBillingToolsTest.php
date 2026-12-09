<?php

namespace Tests\Feature;

use App\ClubUnio\Assistant\AssistantActionTools;
use App\ClubUnio\Assistant\AssistantReadTools;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioReconciliationService;
use App\ClubUnio\Services\ContributionBatchService;
use App\ClubUnio\Services\ContributionInvoiceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Synthetic SQLite fixtures only; no shared DB or real provider. */
class AssistantBillingToolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts' => 'id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN',
            'tenants' => 'id INTEGER PRIMARY KEY, slug TEXT',
            'tenant_accounts' => 'tenant_id INTEGER, account_id INTEGER, role TEXT',
            'member_statuses' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, ends_membership BOOLEAN',
            'members' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, first_name TEXT, last_name TEXT, company TEXT, status_id INTEGER, archived_at TEXT, exit_date TEXT',
            'invoices' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, active BOOLEAN, revision INTEGER',
        ] as $table => $columns) {
            $db->statement('CREATE TABLE clubora.'.$table.' ('.$columns.')');
        }
        $db->table('clubora.accounts')->insert(['id' => 1, 'active' => true, 'api_only' => false]);
        $db->table('clubora.tenants')->insert(['id' => 1, 'slug' => 'synthetic']);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'office']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        DB::disconnect('clubunio');
        parent::tearDown();
    }

    private function calculation(array $changes = []): array
    {
        return array_replace(['member_id' => 7, 'member' => 'Synthetic Player', 'season_id' => 10,
            'season' => 'Synthetic season', 'net_cents' => 12000, 'existing_invoice_id' => null,
            'fingerprint' => str_repeat('a', 64)], $changes);
    }

    public function test_audit_classifies_exceptions_and_exemptions_without_exposing_snapshots(): void
    {
        $this->mock(ContributionBatchService::class)->shouldReceive('preview')->once()->withArgs(
            fn ($actor, $tenant, $season, $after) => $actor->id === 1 && $tenant->id === 1 && $season === 10 && $after === 0
        )->andReturn(['next' => 31, 'rows' => [
            $this->calculation(['email' => 'NEVER-EXPOSE']),
            $this->calculation(['existing_invoice_id' => 91]),
            $this->calculation(['net_cents' => 0]),
            $this->calculation(['creation_blocker' => 'license_required']),
            $this->calculation(['error' => 'Synthetic calculation issue']),
        ]]);
        $result = app(AssistantReadTools::class)->execute(Account::find(1), Tenant::find(1),
            'read_contribution_audit', ['season_id' => 10, 'after' => 0]);
        self::assertSame(['existing' => 1, 'exception' => 2, 'exempt' => 1, 'missing' => 1], $result['counts']);
        self::assertSame(31, $result['next_after']);
        self::assertFalse($result['coverage']['complete']);
        self::assertStringNotContainsString('NEVER-EXPOSE', json_encode($result));
        self::assertStringNotContainsString('fingerprint', json_encode($result));
        Http::assertNothingSent();
    }

    public function test_audit_rechecks_membership_before_calling_domain_service(): void
    {
        $this->mock(ContributionBatchService::class)->shouldNotReceive('preview');
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => 'trainer']);
        try {
            app(AssistantReadTools::class)->execute(Account::find(1), Tenant::find(1),
                'read_contribution_audit', ['season_id' => 10, 'after' => 0]);
            self::fail('Expected denied access');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
    }

    public function test_season_discovery_is_tenant_scoped_and_paginates(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.seasons (id INTEGER PRIMARY KEY, tenant_id INTEGER, active BOOLEAN, name TEXT)');
        foreach (range(1, 22) as $id) {
            $db->table('clubora.seasons')->insert(['id' => $id, 'tenant_id' => 1, 'active' => true, 'name' => 'Synthetic '.$id]);
        }
        $db->table('clubora.seasons')->insert(['id' => 23, 'tenant_id' => 2, 'active' => true, 'name' => 'FOREIGN']);
        $tools = app(AssistantReadTools::class);
        $first = $tools->execute(Account::find(1), Tenant::find(1), 'read_contribution_seasons', ['after' => 0]);
        self::assertSame(22, $first['total']);
        self::assertSame(20, $first['next_after']);
        $last = $tools->execute(Account::find(1), Tenant::find(1), 'read_contribution_seasons', ['after' => 20]);
        self::assertCount(2, $last['rows']);
        self::assertNull($last['next_after']);
        self::assertStringNotContainsString('FOREIGN', json_encode($last));
    }

    public function test_negative_cursor_is_rejected_before_calculation(): void
    {
        $this->mock(ContributionBatchService::class)->shouldNotReceive('preview');
        $this->expectException(ValidationException::class);
        app(AssistantReadTools::class)->execute(Account::find(1), Tenant::find(1),
            'read_contribution_audit', ['season_id' => 10, 'after' => -1]);
    }

    private function draftFixture(): void
    {
        DB::connection('clubunio')->table('clubora.members')->insert(['id' => 7, 'tenant_id' => 1,
            'first_name' => 'Synthetic', 'last_name' => 'Player']);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => 'admin']);
    }

    public function test_draft_requires_unchanged_preview_and_returns_actual_invoice_id(): void
    {
        $this->draftFixture();
        $service = $this->mock(ContributionInvoiceService::class);
        $service->shouldReceive('preview')->twice()->andReturn($this->calculation());
        $service->shouldReceive('create')->once()->withArgs(fn ($a, $t, $id, $season, $fingerprint) => $a->id === 1 && $t->id === 1 && $id === 7 && $season === 10 && $fingerprint === str_repeat('a', 64)
        )->andReturn((new Invoice)->forceFill(['id' => 99, 'revision' => 1]));
        $tools = app(AssistantActionTools::class);
        $actor = Account::find(1);
        $tenant = Tenant::find(1);
        $prepared = $tools->prepare($actor, $tenant, 'prepare_contribution_draft', ['id' => 7, 'season_id' => 10]);
        $result = $tools->execute($actor, $tenant, 'prepare_contribution_draft', $prepared['arguments']);
        self::assertSame(99, $result['invoice_id']);
        self::assertSame('draft', $result['stage']);
        self::assertFalse($result['bexio_verified']);
        Http::assertNothingSent();
    }

    public function test_changed_calculation_cannot_be_confirmed(): void
    {
        $this->draftFixture();
        $service = $this->mock(ContributionInvoiceService::class);
        $service->shouldReceive('preview')->twice()->andReturn($this->calculation(), $this->calculation(['net_cents' => 24000]));
        $service->shouldNotReceive('create');
        $tools = app(AssistantActionTools::class);
        $prepared = $tools->prepare(Account::find(1), Tenant::find(1), 'prepare_contribution_draft', ['id' => 7, 'season_id' => 10]);
        $this->expectException(ValidationException::class);
        $tools->execute(Account::find(1), Tenant::find(1), 'prepare_contribution_draft', $prepared['arguments']);
    }

    public function test_existing_invoice_cannot_be_prepared_again(): void
    {
        $this->draftFixture();
        $this->mock(ContributionInvoiceService::class)->shouldReceive('preview')->once()
            ->andReturn($this->calculation(['existing_invoice_id' => 99]));
        $this->expectException(ValidationException::class);
        app(AssistantActionTools::class)->prepare(Account::find(1), Tenant::find(1),
            'prepare_contribution_draft', ['id' => 7, 'season_id' => 10]);
    }

    public function test_unlinked_bexio_invoice_does_not_trigger_a_provider_call_or_retry(): void
    {
        $service = $this->mock(BexioReconciliationService::class);
        $service->shouldReceive('document')->once()->withArgs(fn ($a, $t, $type, $id) => $a->id === 1 && $t->id === 1 && $type === 'invoice' && $id === 99
        )->andReturn((new Invoice)->forceFill(['id' => 99, 'revision' => 1, 'bexio_invoice_id' => null]));
        $service->shouldNotReceive('previewNow');
        $result = app(AssistantReadTools::class)->execute(Account::find(1), Tenant::find(1),
            'read_invoice_bexio_check', ['invoice_id' => 99]);
        self::assertSame('not_linked', $result['rows'][0]['state']);
        self::assertFalse($result['coverage']['full_transfer_verified']);
        Http::assertNothingSent();
    }

    public function test_bexio_status_result_is_partial_and_detects_concurrent_changes(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.invoices ADD COLUMN bexio_invoice_id TEXT');
        $db->statement('CREATE TABLE clubora.bexio_checks (id INTEGER PRIMARY KEY, tenant_id INTEGER, actor_id INTEGER, object_id INTEGER, object_type TEXT, state TEXT)');
        $db->table('clubora.invoices')->insert(['id' => 99, 'tenant_id' => 1, 'active' => true, 'revision' => 2, 'bexio_invoice_id' => '123']);
        $db->table('clubora.bexio_checks')->insert(['id' => 5, 'tenant_id' => 1, 'actor_id' => 1, 'object_id' => 99, 'object_type' => 'invoice', 'state' => 'unchanged']);
        $service = $this->mock(BexioReconciliationService::class);
        $service->shouldReceive('document')->twice()->andReturn((new Invoice)->forceFill(['id' => 99, 'revision' => 2, 'bexio_invoice_id' => '123']));
        $service->shouldReceive('previewNow')->twice()->andReturn(5);
        $tools = app(AssistantReadTools::class);
        $result = $tools->execute(Account::find(1), Tenant::find(1), 'read_invoice_bexio_check', ['invoice_id' => 99]);
        self::assertSame('status_checked', $result['rows'][0]['state']);
        self::assertFalse($result['coverage']['full_transfer_verified']);
        self::assertFalse($result['coverage']['changes_applied']);
        $db->table('clubora.invoices')->where('id', 99)->update(['revision' => 3]);
        $result = $tools->execute(Account::find(1), Tenant::find(1), 'read_invoice_bexio_check', ['invoice_id' => 99]);
        self::assertSame('stale', $result['rows'][0]['state']);
    }
}
