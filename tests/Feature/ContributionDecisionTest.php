<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\ContributionBexioAdjustmentService;
use App\ClubUnio\Services\ContributionDecisionService;
use App\ClubUnio\Services\ContributionInvoiceAdjustmentService;
use App\ClubUnio\Services\ImpersonationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Stable adjustment boundary; these tests exercise decisions, not adjustment persistence. */
class ContributionDecisionAdjustmentFixture
{
    public array $inspections = [];

    public array $applications = [];

    public array $inspectionTransactionLevels = [];

    public array $applicationTransactionLevels = [];

    public bool $editable = true;

    public bool $rejectApply = false;

    public string $source = 'local';

    public string $fingerprint;

    public function __construct()
    {
        $this->fingerprint = hash('sha256', 'synthetic adjustment context');
    }

    public function inspect(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line): array
    {
        $level = DB::connection('clubunio')->transactionLevel();
        Assert::assertSame(0, $level, 'Provider-like inspection must finish before the write transaction.');
        $this->inspectionTransactionLevels[] = $level;
        $this->inspections[] = [$actor->id, $tenant->id, $invoice->id, $line->id];

        return ['editable' => $this->editable, 'reason' => $this->editable ? null : 'synthetic_read_only',
            'source' => $this->source, 'fingerprint' => $this->fingerprint];
    }

    public function apply(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, array $calculation, string $fingerprint): Invoice
    {
        $this->applicationTransactionLevels[] = DB::connection('clubunio')->transactionLevel();
        $this->applications[] = ['actor' => $actor->id, 'tenant' => $tenant->id, 'invoice' => $invoice->id,
            'line' => $line->id, 'calculation' => $calculation, 'fingerprint' => $fingerprint];
        if ($this->rejectApply) {
            throw ValidationException::withMessages(['contribution' => 'Synthetic adjustment conflict']);
        }

        return $invoice;
    }
}

/** No provider or persistence: verifies only the core-to-saga invocation boundary. */
class ContributionDecisionSagaFixture
{
    public array $calls = [];

    public array $inspection;

    private ?int $invoiceId = null;

    public function __construct(private \Closure $assertUnchanged)
    {
        $this->inspection = ['editable' => true, 'reason' => 'contribution_bexio_adjustments.ready', 'source' => 'bexio',
            'fingerprint' => hash('sha256', 'synthetic stable saga inspection'), 'proof' => 'synthetic-boundary-proof'];
    }

    private function outside(string $method): array
    {
        $level = DB::connection('clubunio')->transactionLevel();
        Assert::assertSame(0, $level, 'Saga '.$method.' must run outside every local transaction.');

        return ['method' => $method, 'transaction_level' => $level];
    }

    public function inspect(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line): array
    {
        $this->calls[] = $this->outside('inspect') + ['actor_id' => $actor->id, 'tenant_id' => $tenant->id,
            'invoice_id' => $invoice->id, 'line_id' => $line->id];

        return $this->inspection;
    }

    public function prepare(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, array $calculation,
        ?int $primaryTeamId, string $decisionFingerprint, array $inspection): object
    {
        $this->calls[] = $this->outside('prepare') + ['actor_id' => $actor->id, 'tenant_id' => $tenant->id,
            'invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'line_id' => $line->id,
            'line_invoice_id' => $line->invoice_id, 'calculation' => $calculation, 'primary_team_id' => $primaryTeamId,
            'decision_fingerprint' => $decisionFingerprint, 'inspection' => $inspection];
        Assert::assertTrue($calculation['confirmed'] ?? false);
        ($this->assertUnchanged)();
        $this->invoiceId = $invoice->id;

        return (object) ['id' => 77];
    }

    public function execute(Account $actor, Tenant $tenant, int $operationId): Invoice
    {
        Assert::assertSame('prepare', $this->calls[array_key_last($this->calls)]['method']);
        $this->calls[] = $this->outside('execute') + ['actor_id' => $actor->id, 'tenant_id' => $tenant->id, 'operation_id' => $operationId];
        ($this->assertUnchanged)();

        return Invoice::where('tenant_id', $tenant->id)->findOrFail($this->invoiceId);
    }
}

final class ContributionDecisionTest extends TestCase
{
    private $db;

    private Account $actor;

    private Tenant $tenant;

    private ContributionDecisionService $service;

    private ContributionDecisionAdjustmentFixture $adjustment;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'cache.default' => 'array', 'session.driver' => 'array',
            'clubunio-contribution-adjustments.enabled' => false,
            'database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends SQLiteGrammar
        {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        foreach ([
            'tenants' => 'slug TEXT,name TEXT',
            'accounts' => 'username TEXT,display_name TEXT,api_only INTEGER DEFAULT 0',
            'tenant_accounts' => 'account_id INTEGER,role TEXT,access_profile_id INTEGER',
            'account_roles' => 'code TEXT',
            'access_profiles' => 'name TEXT,permissions TEXT',
            'members' => 'first_name TEXT,last_name TEXT,company TEXT,member_number INTEGER,legacy_id INTEGER,birth_date TEXT,gender_id INTEGER,honorary INTEGER DEFAULT 0,free_membership INTEGER DEFAULT 0,archived_at TEXT,exit_date TEXT,status_id INTEGER',
            'member_statuses' => 'ends_membership INTEGER DEFAULT 0',
            'seasons' => 'name TEXT', 'teams' => 'name TEXT',
            'team_seasons' => 'team_id INTEGER,season_id INTEGER,label TEXT',
            'team_players' => 'member_id INTEGER,team_season_id INTEGER,invoice_line_id INTEGER',
            'genders' => 'name TEXT',
            'contribution_prices' => 'name TEXT,amount NUMERIC,bexio_article_id INTEGER',
            'contribution_rules' => 'season_id INTEGER,price_id INTEGER,gender_id INTEGER,year_from INTEGER,year_to INTEGER',
            'contribution_policies' => 'season_id INTEGER,basis TEXT,multiple_teams TEXT,UNIQUE(tenant_id,season_id)',
            'contribution_team_rates' => 'season_id INTEGER,team_season_id INTEGER,price_id INTEGER,UNIQUE(tenant_id,season_id,team_season_id)',
            'contribution_primary_teams' => 'season_id INTEGER,member_id INTEGER,team_season_id INTEGER,UNIQUE(tenant_id,season_id,member_id)',
            'families' => 'name TEXT', 'family_members' => 'member_id INTEGER,family_id INTEGER,discount NUMERIC',
            'invoices' => 'member_id INTEGER,season_id INTEGER,invoice_category_id INTEGER,workflow_status_id INTEGER,bexio_invoice_id TEXT',
            'invoice_lines' => 'invoice_id INTEGER,description TEXT,gross_amount NUMERIC,discount NUMERIC,net_amount NUMERIC,contribution INTEGER,status_id INTEGER,bexio_product_id INTEGER',
            'invoice_categories' => 'name TEXT,code TEXT', 'invoice_workflow_statuses' => 'name TEXT,code TEXT',
            'invoice_line_statuses' => 'name TEXT,code TEXT',
            'object_changes' => 'actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT',
        ] as $table => $fields) {
            $this->db->statement('CREATE TABLE clubora.'.$table.'(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,
                active INTEGER DEFAULT 1,revision INTEGER DEFAULT 1,created_at TEXT,updated_at TEXT,'.$fields.')');
        }
        $this->insert('tenants', ['id' => 1, 'name' => 'Synthetic club', 'slug' => 'synthetic']);
        $this->insert('tenants', ['id' => 2, 'tenant_id' => 2, 'name' => 'Foreign club', 'slug' => 'foreign']);
        foreach ([1 => 'admin', 2 => 'office', 3 => 'profile'] as $id => $role) {
            $this->insert('accounts', ['id' => $id, 'username' => 'actor'.$id, 'display_name' => 'Synthetic actor']);
            $this->insert('tenant_accounts', ['account_id' => $id, 'role' => $role, 'access_profile_id' => $id === 3 ? 1 : null]);
        }
        $this->insert('account_roles', ['code' => 'profile']);
        $this->insert('access_profiles', ['id' => 1, 'name' => 'Read only', 'permissions' => json_encode(['contributions.view', 'invoices.view'])]);
        $this->insert('member_statuses', ['id' => 1]);
        $this->insert('members', ['id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member', 'birth_date' => '2010-01-01', 'gender_id' => 1, 'status_id' => 1]);
        $this->insert('members', ['id' => 2, 'tenant_id' => 2, 'first_name' => 'Foreign', 'last_name' => 'Member']);
        $this->insert('genders', ['id' => 1, 'name' => 'Synthetic']);
        foreach ([1 => '2026/27', 2 => '2027/28', 3 => 'Foreign season'] as $id => $name) {
            $this->insert('seasons', ['id' => $id, 'tenant_id' => $id === 3 ? 2 : 1, 'name' => $name]);
        }
        foreach ([1 => 'A', 2 => 'B', 3 => 'Foreign'] as $id => $name) {
            $this->insert('teams', ['id' => $id, 'tenant_id' => $id === 3 ? 2 : 1, 'name' => $name]);
        }
        foreach ([1 => [1, 1, 1], 2 => [1, 1, 2], 3 => [1, 2, 1], 4 => [2, 3, 3], 5 => [1, 1, 1]] as $id => [$tenant, $season, $team]) {
            $this->insert('team_seasons', ['id' => $id, 'tenant_id' => $tenant, 'season_id' => $season, 'team_id' => $team, 'label' => 'Synthetic '.$id]);
        }
        $this->insert('team_players', ['id' => 1, 'member_id' => 1, 'team_season_id' => 1]);
        $this->insert('team_players', ['id' => 2, 'member_id' => 1, 'team_season_id' => 2]);
        $this->insert('contribution_prices', ['id' => 1, 'name' => 'Lower tariff', 'amount' => 250, 'bexio_article_id' => 501]);
        $this->insert('contribution_prices', ['id' => 2, 'name' => 'Higher tariff', 'amount' => 400, 'bexio_article_id' => 502]);
        $this->insert('contribution_rules', ['season_id' => 1, 'price_id' => 1, 'gender_id' => 1, 'year_from' => 2010, 'year_to' => 2010]);
        $this->insert('contribution_policies', ['id' => 1, 'season_id' => 1, 'basis' => 'team', 'multiple_teams' => 'highest_contribution']);
        $this->insert('contribution_team_rates', ['id' => 1, 'season_id' => 1, 'team_season_id' => 1, 'price_id' => 1]);
        $this->insert('contribution_team_rates', ['id' => 2, 'season_id' => 1, 'team_season_id' => 2, 'price_id' => 2]);
        $this->insert('families', ['id' => 1, 'name' => 'Synthetic family']);
        $this->insert('family_members', ['id' => 1, 'member_id' => 1, 'family_id' => 1, 'discount' => 20]);
        $this->insert('invoice_categories', ['id' => 1, 'name' => 'Contribution', 'code' => 'contribution']);
        $this->insert('invoice_workflow_statuses', ['id' => 1, 'name' => 'Draft', 'code' => 'draft']);
        $this->insert('invoice_line_statuses', ['id' => 1, 'name' => 'Pending', 'code' => 'P']);
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->adjustment = new ContributionDecisionAdjustmentFixture;
        $this->app->instance(ContributionInvoiceAdjustmentService::class, $this->adjustment);
        $this->service = app(ContributionDecisionService::class);
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00', 'Europe/Zurich'));
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function insert(string $table, array $data): int
    {
        return $this->db->table('clubora.'.$table)->insertGetId($data + ['tenant_id' => 1]);
    }

    private function preview(?int $primary = null): array
    {
        return $this->service->preview($this->actor, $this->tenant, 1, 1, $primary);
    }

    private function apply(array $plan, string $choice, ?Account $actor = null, ?int $primary = null): Invoice
    {
        return $this->service->apply($actor ?? $this->actor, $this->tenant, 1, 1, $primary ?? $plan['primary_team_id'], $choice, $plan['fingerprint']);
    }

    private function snapshot(): array
    {
        $state = [];
        $tables = ['members', 'contribution_policies', 'contribution_primary_teams', 'contribution_team_rates', 'contribution_prices',
            'team_players', 'family_members', 'invoices', 'invoice_lines', 'object_changes'];
        if ($this->db->getSchemaBuilder()->hasTable('clubora.contribution_bexio_adjustments')) {
            $tables[] = 'contribution_bexio_adjustments';
        }
        foreach ($tables as $table) {
            $state[$table] = $this->db->table('clubora.'.$table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    private function existing(): Invoice
    {
        $this->insert('invoices', ['id' => 10, 'member_id' => 1, 'season_id' => 1, 'invoice_category_id' => 1, 'workflow_status_id' => 1]);
        $this->insert('invoice_lines', ['id' => 20, 'invoice_id' => 10, 'description' => 'Original contribution',
            'gross_amount' => 320, 'discount' => 20, 'net_amount' => 300, 'contribution' => 1, 'status_id' => 1, 'bexio_product_id' => 599]);
        $this->db->table('clubora.team_players')->where('member_id', 1)->update(['invoice_line_id' => 20]);

        return Invoice::findOrFail(10);
    }

    private function adjustmentTable(): void
    {
        // Optional integration table: existing core fixtures deliberately omit it.
        $this->db->statement('CREATE TABLE clubora.contribution_bexio_adjustments(id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id INTEGER,invoice_id INTEGER,actor_id INTEGER,state TEXT NOT NULL,revision INTEGER DEFAULT 1)');
    }

    private function rejects(callable $operation, string $exception = ValidationException::class, ?int $status = null): void
    {
        try {
            $operation();
            self::fail('Unsafe decision accepted');
        } catch (\Throwable $error) {
            self::assertInstanceOf($exception, $error);
            if ($status !== null) {
                self::assertSame($status, $error->getStatusCode());
            }
        }
    }

    public function test_multiple_teams_without_primary_return_selection_context_without_writes_even_with_highest_policy(): void
    {
        $before = $this->snapshot();
        $plan = $this->preview();
        self::assertSame([1, 2], array_column($plan['teams'], 'id'));
        self::assertNull($plan['primary_team_id']);
        self::assertNull($plan['calculation']);
        self::assertSame(trans('contribution_decisions.select_primary'), $plan['error']);
        self::assertNull($plan['existing']);
        self::assertSame([], $plan['allowed_choices']);
        self::assertSame($before, $this->snapshot());
        $this->rejects(fn () => $this->apply($plan, 'create'));
        self::assertSame($before, $this->snapshot());
    }

    public function test_explicit_primary_overrides_highest_only_for_this_member_and_is_saved_only_on_apply(): void
    {
        $before = $this->snapshot();
        $plan = $this->preview(1);
        self::assertSame(1, $plan['primary_team_id']);
        self::assertNull($plan['error']);
        self::assertSame(25000, $plan['calculation']['gross_cents']);
        self::assertSame(23000, $plan['calculation']['net_cents']);
        self::assertSame(['create'], $plan['allowed_choices']);
        self::assertSame($before, $this->snapshot());
        $invoice = $this->apply($plan, 'create');
        self::assertSame(1, $invoice->member_id);
        self::assertSame(1, $invoice->season_id);
        self::assertSame('230.0000', $invoice->activeLines()->sole()->net_amount);
        $primary = $this->db->table('clubora.contribution_primary_teams')->sole();
        self::assertSame(1, $primary->member_id);
        self::assertSame(1, $primary->team_season_id);
        self::assertSame($before['contribution_policies'], $this->snapshot()['contribution_policies']);
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_valid_saved_primary_or_single_team_is_preselected_without_persisting_preview(): void
    {
        $this->insert('contribution_primary_teams', ['id' => 8, 'season_id' => 1, 'member_id' => 1, 'team_season_id' => 1]);
        $before = $this->snapshot();
        $plan = $this->preview();
        self::assertSame(1, $plan['primary_team_id']);
        self::assertSame(25000, $plan['calculation']['gross_cents']);
        self::assertSame($before, $this->snapshot());
        $this->db->table('clubora.contribution_primary_teams')->delete();
        $this->db->table('clubora.team_players')->where('team_season_id', 2)->update(['active' => 0]);
        $before = $this->snapshot();
        $single = $this->preview();
        self::assertSame(1, $single['primary_team_id']);
        self::assertCount(1, $single['teams']);
        self::assertSame($before, $this->snapshot());
    }

    public function test_invalid_saved_primary_is_not_used_and_apply_revises_the_existing_row(): void
    {
        $this->insert('contribution_primary_teams', ['id' => 8, 'season_id' => 1, 'member_id' => 1, 'team_season_id' => 3]);
        self::assertNull($this->preview()['primary_team_id']);
        $this->apply($this->preview(2), 'create');
        $row = $this->db->table('clubora.contribution_primary_teams')->sole();
        self::assertSame(8, $row->id);
        self::assertSame(2, $row->team_season_id);
        self::assertSame(2, $row->revision);
    }

    public function test_existing_keep_preserves_invoice_amounts_and_never_calls_adjustment_apply(): void
    {
        $invoice = $this->existing();
        $before = $this->snapshot();
        $plan = $this->preview(1);
        self::assertSame(10, $plan['existing']['id']);
        self::assertSame(30000, $plan['existing']['net_cents']);
        self::assertSame(-7000, $plan['delta_cents']);
        self::assertSame(['keep', 'adjust'], $plan['allowed_choices']);
        self::assertSame($before, $this->snapshot());
        self::assertSame($invoice->id, $this->apply($plan, 'keep')->id);
        $after = $this->snapshot();
        self::assertSame($before['invoices'], $after['invoices']);
        self::assertSame($before['invoice_lines'], $after['invoice_lines']);
        self::assertSame([], $this->adjustment->applications);
        self::assertSame(1, $this->db->table('clubora.contribution_primary_teams')->value('team_season_id'));
    }

    public function test_keep_is_available_with_calculation_error_but_ambiguous_existing_lines_allow_no_choice(): void
    {
        $this->existing();
        $plan = $this->preview();
        $before = $this->snapshot();
        self::assertNotNull($plan['error']);
        self::assertNull($plan['calculation']);
        self::assertSame(['keep'], $plan['allowed_choices']);
        self::assertSame(10, $this->apply($plan, 'keep')->id);
        self::assertSame($before['invoice_lines'], $this->snapshot()['invoice_lines']);
        self::assertSame([], $this->snapshot()['contribution_primary_teams']);
        $this->insert('invoice_lines', ['invoice_id' => 10, 'description' => 'Ambiguous', 'gross_amount' => 1, 'discount' => 0, 'net_amount' => 1, 'contribution' => 1]);
        $ambiguous = $this->preview(1);
        self::assertSame([], $ambiguous['allowed_choices']);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($ambiguous, 'keep'));
        self::assertSame($before, $this->snapshot());
    }

    public function test_create_rejects_existing_invoice_instead_of_silently_reusing_old_create_idempotency(): void
    {
        $this->existing();
        $plan = $this->preview(1);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_invoice_created_after_preview_rejects_duplicate_create_without_persisting_primary(): void
    {
        $plan = $this->preview(1);
        $this->existing();
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $before['contribution_primary_teams']);
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_adjust_delegates_exact_existing_line_calculation_and_inspected_fingerprint(): void
    {
        $this->existing();
        $plan = $this->preview(2);
        self::assertSame($this->adjustment->fingerprint, $plan['adjustment']['fingerprint']);
        $invoice = $this->apply($plan, 'adjust');
        self::assertSame(10, $invoice->id);
        self::assertCount(1, $this->adjustment->applications);
        self::assertSame(['actor' => 1, 'tenant' => 1, 'invoice' => 10, 'line' => 20,
            'calculation' => $plan['calculation'] + ['confirmed' => true, 'decision_primary_team_id' => 2],
            'fingerprint' => $this->adjustment->fingerprint], $this->adjustment->applications[0]);
        self::assertSame(2, $this->db->table('clubora.contribution_primary_teams')->value('team_season_id'));
    }

    public function test_remote_adjust_delegates_prepare_then_execute_outside_transactions_before_any_local_mutation(): void
    {
        $this->existing();
        $this->db->table('clubora.invoices')->where('id', 10)->update(['bexio_invoice_id' => 'remote-710']);
        config(['clubunio-contribution-adjustments.enabled' => true]);
        $this->adjustment->source = 'bexio';
        $before = $this->snapshot();
        $saga = new ContributionDecisionSagaFixture(fn () => self::assertSame($before, $this->snapshot()));
        $this->app->instance(ContributionBexioAdjustmentService::class, $saga);
        $plan = $this->preview(2);
        self::assertSame($saga->inspection, $plan['adjustment']);
        self::assertContains('adjust', $plan['allowed_choices']);
        self::assertSame('remote-710', $plan['existing']['bexio_id']);
        self::assertSame($before, $this->snapshot());
        $saga->calls = [];
        self::assertSame(10, $this->apply($plan, 'adjust')->id);
        self::assertSame(['inspect', 'prepare', 'execute'], array_column($saga->calls, 'method'));
        self::assertSame([0, 0, 0], array_column($saga->calls, 'transaction_level'));
        self::assertSame(['method' => 'prepare', 'transaction_level' => 0, 'actor_id' => 1, 'tenant_id' => 1,
            'invoice_id' => 10, 'member_id' => 1, 'line_id' => 20, 'line_invoice_id' => 10,
            'calculation' => $plan['calculation'] + ['confirmed' => true], 'primary_team_id' => 2,
            'decision_fingerprint' => $plan['fingerprint'], 'inspection' => $saga->inspection], $saga->calls[1]);
        self::assertSame(['method' => 'execute', 'transaction_level' => 0, 'actor_id' => 1, 'tenant_id' => 1, 'operation_id' => 77], $saga->calls[2]);
        self::assertSame([], $this->adjustment->applications);
        self::assertSame($before, $this->snapshot());
    }

    public function test_remote_zero_calculation_disables_adjust_without_preparing_or_executing_saga(): void
    {
        $this->existing();
        $this->db->table('clubora.invoices')->where('id', 10)->update(['bexio_invoice_id' => 'remote-710']);
        $this->db->table('clubora.members')->where('id', 1)->update(['honorary' => 1]);
        config(['clubunio-contribution-adjustments.enabled' => true]);
        $this->adjustment->source = 'bexio';
        $saga = new ContributionDecisionSagaFixture(fn () => self::fail('Zero-value remote adjustment must not prepare or execute.'));
        $this->app->instance(ContributionBexioAdjustmentService::class, $saga);
        $before = $this->snapshot();
        $plan = $this->preview(2);
        self::assertSame(0, $plan['calculation']['net_cents']);
        self::assertFalse($plan['adjustment']['editable']);
        self::assertSame('contribution_decisions.remote_zero', $plan['adjustment']['reason']);
        self::assertSame(['keep'], $plan['allowed_choices']);
        $this->rejects(fn () => $this->apply($plan, 'adjust'));
        self::assertSame(['inspect', 'inspect'], array_column($saga->calls, 'method'));
        self::assertSame([0, 0], array_column($saga->calls, 'transaction_level'));
        self::assertSame([], $this->adjustment->applications);
        self::assertSame($before, $this->snapshot());
    }

    public static function existingChoices(): array
    {
        return ['keep' => ['keep'], 'adjust' => ['adjust']];
    }

    #[DataProvider('existingChoices')]
    public function test_confirmation_inspects_once_outside_transaction_and_reuses_inspection_for_local_recheck(string $choice): void
    {
        $this->existing();
        $plan = $this->preview(1);
        self::assertSame([0], $this->adjustment->inspectionTransactionLevels);
        $this->adjustment->inspections = [];
        $this->adjustment->inspectionTransactionLevels = [];
        self::assertSame(10, $this->apply($plan, $choice)->id);
        self::assertSame([[1, 1, 10, 20]], $this->adjustment->inspections);
        self::assertSame([0], $this->adjustment->inspectionTransactionLevels);
        if ($choice === 'adjust') {
            self::assertCount(1, $this->adjustment->applicationTransactionLevels);
            self::assertGreaterThan(0, $this->adjustment->applicationTransactionLevels[0]);
        } else {
            self::assertSame([], $this->adjustment->applicationTransactionLevels);
        }
    }

    public function test_uneditable_adjustment_allows_only_keep_and_cannot_write_a_primary_on_rejected_adjust(): void
    {
        $this->existing();
        $this->adjustment->editable = false;
        $plan = $this->preview(1);
        self::assertSame(['keep'], $plan['allowed_choices']);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'adjust'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public static function unresolvedOperationStates(): array
    {
        $cases = [];
        foreach (['pending', 'running', 'uncertain', 'remote_confirmed', 'conflict', 'future_unknown'] as $state) {
            $cases[$state] = [$state];
        }

        return $cases;
    }

    #[DataProvider('unresolvedOperationStates')]
    public function test_every_nonaccepted_operation_blocks_all_choices_including_keep_without_primary_mutation(string $state): void
    {
        $this->existing();
        $this->adjustmentTable();
        $this->insert('contribution_primary_teams', ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 1]);
        $id = $this->insert('contribution_bexio_adjustments', ['invoice_id' => 10, 'actor_id' => 1, 'state' => $state]);
        $before = $this->snapshot();
        $plan = $this->preview(2);
        self::assertSame($id, $plan['pending_operation']['id']);
        self::assertSame($state, $plan['pending_operation']['state']);
        self::assertFalse($plan['pending_operation']['can_reconcile']);
        self::assertFalse($plan['adjustment']['editable']);
        self::assertSame('contribution_decisions.pending_adjustment', $plan['adjustment']['reason']);
        self::assertSame([], $plan['allowed_choices']);
        self::assertSame($before, $this->snapshot());
        $this->db->flushQueryLog();
        $this->db->enableQueryLog();
        foreach (['keep', 'create', 'adjust'] as $choice) {
            $this->rejects(fn () => $this->apply($plan, $choice));
        }
        $writes = array_filter($this->db->getQueryLog(), fn ($query) => preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query['query']));
        $this->db->disableQueryLog();
        self::assertSame([], array_values($writes));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_optional_table_filters_accepted_other_invoice_and_foreign_tenant_operations_but_not_other_actors(): void
    {
        $this->existing();
        $this->adjustmentTable();
        $this->insert('contribution_bexio_adjustments', ['invoice_id' => 10, 'actor_id' => 1, 'state' => 'accepted']);
        $this->insert('contribution_bexio_adjustments', ['invoice_id' => 99, 'actor_id' => 1, 'state' => 'uncertain']);
        $this->insert('contribution_bexio_adjustments', ['tenant_id' => 2, 'invoice_id' => 10, 'actor_id' => 1, 'state' => 'uncertain']);
        $before = $this->snapshot();
        $plan = $this->preview(2);
        self::assertNull($plan['pending_operation']);
        self::assertSame(['keep', 'adjust'], $plan['allowed_choices']);
        self::assertSame($before, $this->snapshot());
        $id = $this->insert('contribution_bexio_adjustments', ['invoice_id' => 10, 'actor_id' => 2, 'state' => 'uncertain']);
        $before = $this->snapshot();
        $blocked = $this->preview(2);
        self::assertSame($id, $blocked['pending_operation']['id']);
        self::assertSame([], $blocked['allowed_choices']);
        self::assertFalse($blocked['pending_operation']['can_reconcile']);
        $this->rejects(fn () => $this->apply($blocked, 'keep'));
        self::assertSame($before, $this->snapshot());
    }

    public function test_operation_appearing_after_preview_invalidates_fingerprint_before_any_keep_write(): void
    {
        $this->existing();
        $this->adjustmentTable();
        $plan = $this->preview(2);
        $this->insert('contribution_bexio_adjustments', ['invoice_id' => 10, 'actor_id' => 1, 'state' => 'uncertain']);
        $before = $this->snapshot();
        $fresh = $this->preview(2);
        self::assertNotSame($plan['fingerprint'], $fresh['fingerprint']);
        self::assertSame([], $fresh['allowed_choices']);
        $this->rejects(fn () => $this->apply($plan, 'keep'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_reconcile_requires_write_rights_and_remains_disabled_without_remote_opt_in(): void
    {
        $this->existing();
        $this->adjustmentTable();
        $this->insert('contribution_bexio_adjustments', ['invoice_id' => 10, 'actor_id' => 1, 'state' => 'uncertain']);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->service->reconcile(Account::findOrFail(3), $this->tenant, 1, 1), HttpException::class, 403);
        $this->rejects(fn () => $this->service->reconcile($this->actor, $this->tenant, 1, 1));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_adjustment_failure_rolls_back_the_preceding_primary_selection_and_audit(): void
    {
        $this->existing();
        $plan = $this->preview(1);
        $before = $this->snapshot();
        $this->adjustment->rejectApply = true;
        $this->rejects(fn () => $this->apply($plan, 'adjust'));
        self::assertCount(1, $this->adjustment->applications);
        self::assertSame($before, $this->snapshot());
    }

    public static function sourceChanges(): array
    {
        return ['selected tariff revision' => ['contribution_team_rates', 1, ['revision' => 2]],
            'other tariff revision' => ['contribution_team_rates', 2, ['revision' => 2]],
            'tariff amount' => ['contribution_prices', 1, ['amount' => 251]],
            'policy revision' => ['contribution_policies', 1, ['revision' => 2]],
            'family discount' => ['family_members', 1, ['discount' => 25]],
            'family flag' => ['family_members', 1, ['active' => 0]],
            'honorary flag' => ['members', 1, ['honorary' => 1]],
            'free membership flag' => ['members', 1, ['free_membership' => 1]],
            'roster revision' => ['team_players', 2, ['revision' => 2]]];
    }

    #[DataProvider('sourceChanges')]
    public function test_source_drift_rejects_before_any_primary_invoice_or_audit_write(string $table, int $id, array $change): void
    {
        $plan = $this->preview(1);
        $this->db->table('clubora.'.$table)->where('id', $id)->update($change);
        $before = $this->snapshot();
        $this->db->flushQueryLog();
        $this->db->enableQueryLog();
        $this->rejects(fn () => $this->apply($plan, 'create'));
        $writes = array_filter($this->db->getQueryLog(), fn ($query) => preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query['query']));
        $this->db->disableQueryLog();
        self::assertSame([], array_values($writes));
        self::assertSame($before, $this->snapshot());
    }

    public function test_existing_line_revision_and_adjustment_fingerprint_are_part_of_decision_context(): void
    {
        $this->existing();
        $plan = $this->preview(1);
        $this->db->table('clubora.invoice_lines')->where('id', 20)->increment('revision');
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'adjust'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
        $fresh = $this->preview(1);
        $this->adjustment->fingerprint = hash('sha256', 'changed external inspection');
        $this->rejects(fn () => $this->apply($fresh, 'adjust'));
        self::assertSame($before, $this->snapshot());
    }

    public function test_fingerprint_is_bound_to_actor_primary_tenant_and_current_day(): void
    {
        $plan = $this->preview(1);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create', Account::findOrFail(2)));
        $this->rejects(fn () => $this->apply($plan, 'create', primary: 2));
        self::assertNotSame($plan['fingerprint'], $this->preview(2)['fingerprint']);
        $this->travelTo(now()->addDay());
        $this->rejects(fn () => $this->apply($plan, 'create'));
        self::assertSame($before, $this->snapshot());
        $this->rejects(fn () => $this->service->apply($this->actor, Tenant::findOrFail(2), 1, 1, 1, 'create', $plan['fingerprint']), HttpException::class, 403);
    }

    public function test_foreign_unassigned_wrong_season_or_inactive_team_and_foreign_member_are_denied(): void
    {
        $before = $this->snapshot();
        foreach ([0, -1, 3, 4, 5, 999] as $team) {
            $this->rejects(fn () => $this->preview($team));
        }
        $this->rejects(fn () => $this->service->preview($this->actor, $this->tenant, 2, 1, 1), ModelNotFoundException::class);
        $this->rejects(fn () => $this->service->preview($this->actor, $this->tenant, 1, 3, 1), ModelNotFoundException::class);
        self::assertSame($before, $this->snapshot());
        $this->db->table('clubora.team_players')->where('id', 2)->update(['active' => 0]);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->preview(2));
        self::assertSame($before, $this->snapshot());
    }

    public function test_read_only_actor_can_preview_but_cannot_confirm_create_keep_or_adjust(): void
    {
        $reader = Account::findOrFail(3);
        $plan = $this->service->preview($reader, $this->tenant, 1, 1, 1);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create', $reader), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
        $this->existing();
        $plan = $this->service->preview($reader, $this->tenant, 1, 1, 1);
        $before = $this->snapshot();
        foreach (['keep', 'adjust'] as $choice) {
            $this->rejects(fn () => $this->apply($plan, $choice, $reader), HttpException::class, 403);
        }
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->adjustment->applications);
    }

    public function test_create_only_profile_can_create_but_cannot_keep_or_adjust_existing_invoice(): void
    {
        $this->db->table('clubora.access_profiles')->where('id', 1)->update(['permissions' => json_encode([
            'contributions.view', 'contributions.create', 'invoices.view', 'invoices.create',
        ])]);
        $actor = Account::findOrFail(3);
        $plan = $this->service->preview($actor, $this->tenant, 1, 1, 1);
        $invoice = $this->apply($plan, 'create', $actor);
        self::assertSame(1, $invoice->member_id);
        $existing = $this->service->preview($actor, $this->tenant, 1, 1, 1);
        $before = $this->snapshot();
        foreach (['keep', 'adjust'] as $choice) {
            $this->rejects(fn () => $this->apply($existing, $choice, $actor), HttpException::class, 403);
        }
        self::assertSame($before, $this->snapshot());
    }

    public function test_update_only_profile_can_keep_and_adjust_but_cannot_create(): void
    {
        $this->db->table('clubora.access_profiles')->where('id', 1)->update(['permissions' => json_encode([
            'contributions.view', 'contributions.update', 'invoices.view', 'invoices.update',
        ])]);
        $actor = Account::findOrFail(3);
        $plan = $this->service->preview($actor, $this->tenant, 1, 1, 1);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create', $actor), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
        $this->existing();
        $this->insert('contribution_primary_teams', ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 1]);
        foreach (['keep', 'adjust'] as $choice) {
            $fresh = $this->service->preview($actor, $this->tenant, 1, 1, 1);
            self::assertSame(10, $this->apply($fresh, $choice, $actor)->id);
        }
        self::assertCount(1, $this->adjustment->applications);
    }

    public function test_preview_language_does_not_change_source_fingerprint_or_write_primary(): void
    {
        app()->setLocale('de');
        $german = $this->preview(1);
        app()->setLocale('en');
        $english = $this->preview(1);
        self::assertSame($german['fingerprint'], $english['fingerprint']);
        self::assertSame($german['calculation'], $english['calculation']);
        self::assertSame([], $this->snapshot()['contribution_primary_teams']);
    }

    public function test_fresh_role_and_actor_guards_reject_revocation_despite_cached_render_permissions(): void
    {
        $plan = $this->preview(1);
        $request = Request::create('/livewire/update', 'POST');
        $cached = ['account' => 1, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        $request->attributes->set(BackofficeReadContext::class, $cached);
        $this->app->instance('request', $request);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'trainer']);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($plan, 'create'), HttpException::class, 403);
        self::assertSame($before, $this->snapshot());
        self::assertSame($cached, request()->attributes->get(BackofficeReadContext::class));
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'admin']);
        foreach (['active' => 0, 'api_only' => 1] as $field => $value) {
            $this->db->table('clubora.accounts')->where('id', 1)->update([$field => $value]);
            $this->rejects(fn () => $this->preview(1), HttpException::class, 403);
            $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => 1, 'api_only' => 0]);
        }
    }

    public function test_impersonated_confirmation_and_invalid_choices_or_fingerprints_never_write(): void
    {
        $plan = $this->preview(1);
        $before = $this->snapshot();
        request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 1, 'target_id' => 1]);
        $this->rejects(fn () => $this->apply($plan, 'create'), HttpException::class, 403);
        request()->attributes->remove('clubunio_impersonation');
        request()->setLaravelSession(session()->driver());
        session()->put(ImpersonationService::KEY, 'synthetic');
        $this->rejects(fn () => $this->apply($plan, 'create'), HttpException::class, 403);
        session()->forget(ImpersonationService::KEY);
        foreach (['unknown', 'send', 'pay'] as $choice) {
            $this->rejects(fn () => $this->apply($plan, $choice));
        }
        foreach (['', 'invalid', str_repeat('A', 64)] as $fingerprint) {
            $this->rejects(fn () => $this->service->apply($this->actor, $this->tenant, 1, 1, 1, 'create', $fingerprint));
        }
        self::assertSame($before, $this->snapshot());
    }
}
