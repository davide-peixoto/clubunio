<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ContributionBexioAdjustmentClient;
use App\ClubUnio\Services\ContributionBexioAdjustmentService;
use App\ClubUnio\Services\ContributionInvoiceService;
use App\ClubUnio\Services\ModulePermissionService;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Synthetic tariff boundary; real intent persistence, local models, locks and audit below. */
class ContributionBexioCalculationFixture extends ContributionInvoiceService
{
    public int $gross = 25000;

    public ?int $product = null;

    public function preview(Account $actor, Tenant $tenant, int $memberId, int $seasonId, ?int $primaryTeamId = null): array
    {
        $value = ['member_id' => $memberId, 'season_id' => $seasonId, 'gross_cents' => $this->gross, 'discount_cents' => 2000,
            'net_cents' => $this->gross - 2000, 'bexio_product_id' => $this->product, 'existing_invoice_id' => 10];

        return $value + ['fingerprint' => hash('sha256', json_encode([$value, $primaryTeamId]))];
    }
}

class ContributionBexioPermissionFixture
{
    public bool $allowed = true;

    public function allows(Account $actor, Tenant $tenant, string $module, string $function): bool
    {
        return $this->allowed;
    }

    public function authorize(Account $actor, Tenant $tenant, string $module, string $function): void
    {
        if (! $this->allowed) {
            throw ValidationException::withMessages(['contribution' => 'Synthetic revoked permission']);
        }
    }
}

class ContributionBexioClientFixture extends ContributionBexioAdjustmentClient
{
    public array $remote = [];

    public int $posts = 0;

    public int $reads = 0;

    public array $lastPayload = [];

    public string $connection;

    public bool $timeout = false;

    public bool $timeoutAccepted = false;

    public ?\Closure $afterPost = null;

    public ?\Closure $beforePost = null;

    public function __construct()
    {
        $this->connection = hash('sha256', 'synthetic connection');
    }

    public function connectionHash(Tenant $tenant): string
    {
        $this->gate($tenant);

        return $this->connection;
    }

    public function read(Tenant $tenant, string $invoiceId, string $connectionHash): array
    {
        Assert::assertSame(0, DB::connection('clubunio')->transactionLevel());
        $this->reads++;

        return $this->remote;
    }

    public function update(Tenant $tenant, string $invoiceId, string $positionId, string $type, array $payload, string $connectionHash): void
    {
        Assert::assertSame(0, DB::connection('clubunio')->transactionLevel());
        Assert::assertSame('running', DB::connection('clubunio')->table('clubora.contribution_bexio_adjustments')->orderByDesc('id')->value('state'));
        $this->posts++;
        $this->lastPayload = $payload;
        if ($this->beforePost) {
            ($this->beforePost)();
        }
        if (! $this->timeout || $this->timeoutAccepted) {
            $this->remote['positions'][0] = array_replace($this->remote['positions'][0], $payload);
            $this->remote['positions'][0]['position_total'] = $payload['unit_price'];
            foreach (['total', 'total_net', 'total_gross', 'total_remaining_payments'] as $field) {
                $this->remote[$field] = $payload['unit_price'];
            }
            $this->remote['updated_at'] = '2026-12-01T12:01:00';
        }
        if ($this->afterPost) {
            ($this->afterPost)();
        }
        if ($this->timeout) {
            throw new \RuntimeException('Synthetic timeout');
        }
    }
}

final class ContributionBexioAdjustmentTest extends TestCase
{
    private $db;

    private Account $actor;

    private Tenant $tenant;

    private Invoice $invoice;

    private InvoiceLine $line;

    private ContributionBexioAdjustmentService $service;

    private ContributionBexioClientFixture $client;

    private ContributionBexioCalculationFixture $calc;

    private ContributionBexioPermissionFixture $permissions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.locale' => 'de', 'cache.default' => 'array',
            'database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'clubunio-contribution-adjustments.enabled' => true, 'clubunio-contribution-adjustments.tenant_ids' => [1],
            'clubunio-contribution-adjustments.sandbox_only' => true]);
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
            'tenants' => 'name TEXT,slug TEXT',
            'accounts' => 'username TEXT,active INTEGER DEFAULT 1,api_only INTEGER DEFAULT 0',
            // Deliberately NO active column: real member eligibility is archive/exit/status based.
            'members' => 'first_name TEXT,last_name TEXT,archived_at TEXT,exit_date TEXT,status_id INTEGER',
            'member_statuses' => 'ends_membership INTEGER DEFAULT 0',
            'invoice_workflow_statuses' => 'code TEXT,active INTEGER DEFAULT 1',
            'invoice_line_statuses' => 'code TEXT,active INTEGER DEFAULT 1',
            'invoices' => 'member_id INTEGER,season_id INTEGER,status_id INTEGER,workflow_status_id INTEGER,active INTEGER DEFAULT 1,legacy_id INTEGER,bexio_invoice_id TEXT,tax_mode TEXT DEFAULT "exempt",cash_rounding INTEGER DEFAULT 0,rounding_cents INTEGER DEFAULT 0',
            'invoice_lines' => 'invoice_id INTEGER,description TEXT,gross_amount NUMERIC,discount NUMERIC,net_amount NUMERIC,active INTEGER DEFAULT 1,legacy_id INTEGER,contribution INTEGER,status_id INTEGER,tax_snapshot TEXT,bexio_product_id INTEGER,bexio_catalog_article_id INTEGER',
            'bexio_sandbox_dispatches' => 'invoice_id INTEGER,kind TEXT,state TEXT,source_trial_id INTEGER,reference TEXT,remote_id TEXT,connection_hash TEXT,payload TEXT',
            'bexio_invoice_imports' => 'invoice_id INTEGER', 'credit_notes' => 'invoice_id INTEGER', 'refunds' => 'invoice_id INTEGER',
            'customer_credit_allocations' => 'invoice_id INTEGER', 'erpnext_invoice_transfers' => 'invoice_id INTEGER',
            'bexio_balances' => 'object_type TEXT,object_id INTEGER,remote_id TEXT,remote_status TEXT,total_cents INTEGER,paid_cents INTEGER,credit_cents INTEGER,remaining_cents INTEGER,observed_at TEXT', 'bexio_invoice_actions' => 'dispatch_id INTEGER', 'bexio_financial_actions' => 'dispatch_id INTEGER',
            'sync_work_items' => 'object_id INTEGER,state TEXT',
            'contribution_primary_teams' => 'season_id INTEGER,member_id INTEGER,team_season_id INTEGER,active INTEGER DEFAULT 1',
            'team_players' => 'member_id INTEGER,team_season_id INTEGER,invoice_line_id INTEGER,active INTEGER DEFAULT 1',
            'seasons' => 'name TEXT,active INTEGER DEFAULT 1', 'team_seasons' => 'season_id INTEGER,active INTEGER DEFAULT 1',
            'object_changes' => 'actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT',
            'contribution_bexio_adjustments' => 'actor_id INTEGER,invoice_id INTEGER,invoice_line_id INTEGER,dispatch_id INTEGER,primary_team_id INTEGER,remote_invoice_id TEXT,remote_position_id TEXT,connection_hash TEXT,binding_hash TEXT,local_hash TEXT,decision_fingerprint TEXT,idempotency_hash TEXT,state TEXT,calculation TEXT,mapping_payload TEXT,after_position TEXT,remote_before TEXT,remote_after TEXT,reason TEXT,started_at TEXT,confirmed_at TEXT,finished_at TEXT,UNIQUE(tenant_id,idempotency_hash)',
            'contribution_bexio_adjustment_events' => 'adjustment_id INTEGER,actor_id INTEGER,state TEXT,reason TEXT',
        ] as $table => $fields) {
            $revision = in_array($table, ['invoices', 'accounts', 'contribution_primary_teams', 'contribution_bexio_adjustments'], true)
                ? 'revision INTEGER DEFAULT 1,' : '';
            $this->db->statement('CREATE TABLE clubora.'.$table.'(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,'.$revision.'created_at TEXT,updated_at TEXT,'.$fields.')');
        }
        $this->db->statement("CREATE UNIQUE INDEX clubora.adjustment_active ON contribution_bexio_adjustments(tenant_id,invoice_id) WHERE state <> 'accepted'");
        $this->insert('tenants', ['id' => 1, 'name' => 'Synthetic club', 'slug' => 'synthetic']);
        $this->insert('accounts', ['id' => 1, 'username' => 'synthetic']);
        $this->insert('member_statuses', ['id' => 1]);
        $this->insert('members', ['id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member', 'status_id' => 1]);
        $this->insert('invoice_workflow_statuses', ['id' => 1, 'code' => 'released']);
        $this->insert('invoice_line_statuses', ['id' => 1, 'code' => 'P']);
        $this->insert('invoices', ['id' => 10, 'member_id' => 1, 'season_id' => 1, 'workflow_status_id' => 1, 'bexio_invoice_id' => '123']);
        $this->insert('invoice_lines', ['id' => 20, 'invoice_id' => 10, 'description' => 'Synthetic contribution', 'gross_amount' => 320, 'discount' => 20, 'net_amount' => 300, 'contribution' => 1, 'status_id' => 1]);
        $this->client = new ContributionBexioClientFixture;
        $p = ['type' => 'KbPositionCustom', 'amount' => '1', 'unit_id' => 1, 'tax_id' => 2, 'unit_price' => '300.00',
            'text' => 'Synthetic contribution<br>Brutto CHF 320.00 / Rabatt CHF 20.00 / Endbetrag CHF 300.00'];
        $mapping = ['contact_id' => 7, 'currency_id' => 1, 'mwst_type' => 2, 'mwst_is_net' => true, 'api_reference' => 'clubunio-sandbox:synthetic', 'positions' => [$p]];
        $this->insert('bexio_sandbox_dispatches', ['id' => 30, 'invoice_id' => 10, 'kind' => 'invoice', 'state' => 'accepted', 'source_trial_id' => 4,
            'reference' => 'synthetic', 'remote_id' => '123', 'connection_hash' => $this->client->connection, 'payload' => json_encode($mapping)]);
        $this->insert('object_changes', ['object_type' => 'invoices', 'object_id' => 10, 'after_value' => json_encode(['action' => 'contribution_draft', 'line_id' => 20])]);
        $this->client->remote = array_replace($mapping, ['id' => 123, 'kb_item_status_id' => 7, 'total' => '300.00', 'total_net' => '300.00', 'total_gross' => '300.00',
            'total_remaining_payments' => '300.00', 'total_taxes' => '0.00', 'total_received_payments' => '0.00', 'total_credit_vouchers' => '0.00',
            'updated_at' => '2026-12-01T12:00:00', 'positions' => [array_replace($p, ['id' => 77, 'account_id' => 99,
                'amount_reserved' => '1.000000', 'amount_open' => '1.000000', 'amount_completed' => '0.000000',
                'position_total' => '300.00', 'tax_value' => '0.00', 'discount_in_percent' => '0.00', 'parent_id' => null, 'is_optional' => false])]]);
        $this->calc = new ContributionBexioCalculationFixture;
        $this->permissions = new ContributionBexioPermissionFixture;
        $this->app->instance(ContributionBexioAdjustmentClient::class, $this->client);
        $this->app->instance(ContributionInvoiceService::class, $this->calc);
        $this->app->instance(ModulePermissionService::class, $this->permissions);
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(1);
        $this->invoice = Invoice::findOrFail(10);
        $this->line = InvoiceLine::findOrFail(20);
        $this->service = new ContributionBexioAdjustmentService;
        Http::preventStrayRequests();
    }

    private function insert(string $table, array $value): void
    {
        $this->db->table('clubora.'.$table)->insert($value + ['tenant_id' => 1]);
    }

    private function inspect(): array
    {
        return $this->service->inspect($this->actor, $this->tenant, $this->invoice, $this->line);
    }

    private function prepare(?array $inspection = null): object
    {
        return $this->service->prepare($this->actor, $this->tenant, $this->invoice, $this->line,
            $this->calc->preview($this->actor, $this->tenant, 1, 1) + ['confirmed' => true], null, hash('sha256', 'reviewed decision'), $inspection ?? $this->inspect());
    }

    private function state(int $id): string
    {
        return $this->db->table('clubora.contribution_bexio_adjustments')->where('id', $id)->value('state');
    }

    private function denied(callable $action): void
    {
        try {
            $action();
            self::fail('Unsafe operation accepted');
        } catch (ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
    }

    public function test_stable_inspection_durable_prepare_exact_single_post_and_idempotent_execution(): void
    {
        $a = $this->inspect();
        $b = $this->inspect();
        self::assertTrue($a['editable'], $a['reason']);
        self::assertSame($a['fingerprint'], $b['fingerprint']);
        self::assertNotSame($a['proof'], $b['proof']);
        $row = $this->prepare($a);
        self::assertSame('pending', $this->state($row->id));
        self::assertSame($row->id, $this->prepare($a)->id);
        self::assertSame(0, $this->client->posts);
        self::assertSame('300.0000', $this->line->fresh()->net_amount);
        $invoice = $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(2, $invoice->revision);
        self::assertSame('230.0000', $this->line->fresh()->net_amount);
        self::assertSame(1, $this->client->posts);
        self::assertSame(['amount' => '1', 'unit_id' => 1, 'tax_id' => 2, 'account_id' => 99,
            'amount_reserved' => '1.000000', 'amount_open' => '1.000000', 'amount_completed' => '0.000000', 'discount_in_percent' => '0.00',
            'unit_price' => '230.00', 'text' => 'Synthetic contribution<br>Brutto CHF 250.00 / Rabatt CHF 20.00 / Endbetrag CHF 230.00'], $this->client->lastPayload);
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame(1, $this->client->posts);
        self::assertSame(1, $this->db->table('clubora.bexio_sandbox_dispatches')->count());
        self::assertSame(['pending', 'running', 'remote_confirmed', 'accepted'], $this->db->table('clubora.contribution_bexio_adjustment_events')->orderBy('id')->pluck('state')->all());
    }

    public function test_timeout_after_acceptance_reconciles_without_another_post(): void
    {
        $row = $this->prepare();
        $this->client->timeout = $this->client->timeoutAccepted = true;
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        self::assertSame('uncertain', $this->state($row->id));
        self::assertSame('300.0000', $this->line->fresh()->net_amount);
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(1, $this->client->posts);
    }

    public function test_timeout_without_acceptance_or_crashed_running_never_replays(): void
    {
        $row = $this->prepare();
        $this->client->timeout = true;
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        $this->db->table('clubora.contribution_bexio_adjustments')->where('id', $row->id)->update(['state' => 'running']);
        $this->denied(fn () => $this->service->reconcile($this->actor, $this->tenant, $row->id));
        self::assertSame(1, $this->client->posts);
        self::assertSame('uncertain', $this->state($row->id));
        $inspection = $this->inspect();
        self::assertSame($row->id, $inspection['pending_operation_id']);
        self::assertSame('uncertain', $inspection['pending_operation_state']);
    }

    public function test_post_acceptance_local_drift_retains_remote_proof_without_false_rollback(): void
    {
        $row = $this->prepare();
        $this->client->afterPost = fn () => $this->db->table('clubora.invoice_lines')->where('id', 20)->update(['description' => 'Concurrent edit']);
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        self::assertSame('remote_confirmed', $this->state($row->id));
        self::assertSame('300.0000', $this->line->fresh()->net_amount);
        self::assertSame('230.00', $this->client->remote['total']);
        self::assertSame(1, $this->client->posts);
    }

    public function test_revoked_rights_after_post_keep_proof_and_prevent_local_finalization(): void
    {
        $row = $this->prepare();
        $this->client->afterPost = function () {
            $this->permissions->allowed = false;
        };
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        // The next read needs current rights; persisted running cannot be resent even after a crash.
        self::assertSame('running', $this->state($row->id));
        self::assertSame('300.0000', $this->line->fresh()->net_amount);
        $this->permissions->allowed = true;
        $this->service->reconcile($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(1, $this->client->posts);
    }

    public function test_remote_header_or_position_drift_blocks_before_post(): void
    {
        $row = $this->prepare();
        $this->client->remote['contact_id'] = 999;
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        self::assertSame('conflict', $this->state($row->id));
        self::assertSame(0, $this->client->posts);
    }

    public function test_after_get_checks_the_complete_header_not_just_total(): void
    {
        $row = $this->prepare();
        $this->client->afterPost = function () {
            $this->client->remote['unreviewed_field'] = 'drift';
        };
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        self::assertSame('uncertain', $this->state($row->id));
        self::assertSame('300.0000', $this->line->fresh()->net_amount);
    }

    public function test_false_flags_foreign_tenant_transaction_tampered_proof_and_expired_members_fail_closed(): void
    {
        config(['clubunio-contribution-adjustments.enabled' => false]);
        self::assertFalse($this->inspect()['editable']);
        self::assertSame(0, $this->client->reads);
        config(['clubunio-contribution-adjustments.enabled' => true]);
        $proof = $this->inspect();
        $proof['proof'] .= 'tamper';
        $this->denied(fn () => $this->prepare($proof));
        $this->db->beginTransaction();
        try {
            self::assertFalse($this->inspect()['editable']);
        } finally {
            $this->db->rollBack();
        }
        $this->db->table('clubora.members')->where('id', 1)->update(['exit_date' => now('Europe/Zurich')->toDateString()]);
        self::assertFalse($this->inspect()['editable']);
        $this->db->table('clubora.members')->where('id', 1)->update(['exit_date' => null]);
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => 1]);
        self::assertFalse($this->inspect()['editable']);
        self::assertSame(0, $this->client->posts);
    }

    public function test_multiple_positions_imports_payments_and_changed_tariff_are_not_adjusted(): void
    {
        $a = $this->inspect();
        $oldCalc = $this->calc->preview($this->actor, $this->tenant, 1, 1);
        $this->calc->gross++;
        $this->denied(fn () => $this->service->prepare($this->actor, $this->tenant, $this->invoice, $this->line,
            $oldCalc + ['confirmed' => true], null, hash('sha256', 'reviewed decision'), $a));
        $this->insert('bexio_invoice_imports', ['invoice_id' => 10]);
        self::assertFalse($this->inspect()['editable']);
        $this->db->table('clubora.bexio_invoice_imports')->delete();
        $this->client->remote['total_received_payments'] = '1.00';
        self::assertFalse($this->inspect()['editable']);
        $this->client->remote['total_received_payments'] = '0.00';
        $this->insert('invoice_lines', ['invoice_id' => 10, 'description' => 'Other']);
        self::assertFalse($this->inspect()['editable']);
        self::assertSame(0, $this->client->posts);
    }

    public function test_native_sql_compiler_is_pure_and_retains_partial_unique_and_tenant_foreign_keys(): void
    {
        $migration = require base_path('database/clubunio/2026_12_01_050010_contribution_bexio_adjustments.php');
        $sql = $migration->sql();
        self::assertStringContainsString("WHERE state <> 'accepted'", $sql);
        self::assertStringContainsString('FOREIGN KEY(tenant_id,invoice_id,invoice_line_id)', $sql);
        self::assertStringContainsString('FOREIGN KEY(tenant_id,invoice_id,dispatch_id)', $sql);
        self::assertStringContainsString('CHECK(revision > 0)', $sql);
        self::assertSame($sql, $migration->sql());
    }

    public function test_primary_is_saved_only_with_proven_local_finalization(): void
    {
        $this->insert('seasons', ['id' => 1, 'name' => 'Synthetic season']);
        $this->insert('team_seasons', ['id' => 1, 'season_id' => 1]);
        $this->insert('team_players', ['member_id' => 1, 'team_season_id' => 1, 'invoice_line_id' => 20]);
        $inspection = $this->inspect();
        self::assertTrue($inspection['editable'], $inspection['reason']);
        $row = $this->service->prepare($this->actor, $this->tenant, $this->invoice, $this->line,
            $this->calc->preview($this->actor, $this->tenant, 1, 1, 1) + ['confirmed' => true], 1, hash('sha256', 'selected primary'), $inspection);
        self::assertSame(0, $this->db->table('clubora.contribution_primary_teams')->count());
        $this->client->beforePost = function () {
            self::assertSame(0, $this->db->table('clubora.contribution_primary_teams')->count());
        };
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(1, $this->db->table('clubora.contribution_primary_teams')->value('team_season_id'));
    }

    public function test_zero_payment_mirror_and_cash_rounding_flag_with_zero_difference_are_supported(): void
    {
        $this->db->table('clubora.invoices')->where('id', 10)->update(['cash_rounding' => 1]);
        $this->insert('bexio_balances', ['object_type' => 'invoice', 'object_id' => 10, 'remote_id' => '123', 'remote_status' => '7',
            'total_cents' => 30000, 'remaining_cents' => 30000, 'paid_cents' => 0, 'credit_cents' => 0]);
        $row = $this->prepare();
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(0, $this->invoice->fresh()->rounding_cents);
    }

    public function test_second_adjustment_uses_accepted_mapping_without_rewriting_original_dispatch(): void
    {
        $original = $this->db->table('clubora.bexio_sandbox_dispatches')->value('payload');
        $first = $this->prepare();
        $this->service->execute($this->actor, $this->tenant, $first->id);
        $this->calc->gross = 27000;
        $second = $this->prepare();
        $this->service->execute($this->actor, $this->tenant, $second->id);
        self::assertSame('accepted', $this->state($second->id));
        self::assertSame(2, $this->client->posts);
        self::assertSame('250.0000', $this->line->fresh()->net_amount);
        self::assertSame($original, $this->db->table('clubora.bexio_sandbox_dispatches')->value('payload'));
    }

    public function test_english_discount_text_uses_catalog_and_retains_original_description(): void
    {
        app()->setLocale('en');
        $this->db->table('clubora.invoice_lines')->where('id', 20)->update(['gross_amount' => 300, 'discount' => 0]);
        $dispatch = $this->db->table('clubora.bexio_sandbox_dispatches')->first();
        $mapping = json_decode($dispatch->payload, true);
        $mapping['positions'][0]['text'] = 'Synthetic contribution';
        $this->db->table('clubora.bexio_sandbox_dispatches')->where('id', 30)->update(['payload' => json_encode($mapping)]);
        $this->client->remote['positions'][0]['text'] = 'Synthetic contribution';
        $row = $this->prepare();
        $after = json_decode($row->after_position, true);
        self::assertSame('Synthetic contribution<br>Gross CHF 250.00 / Discount CHF 20.00 / Total CHF 230.00', $after['text']);
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('Synthetic contribution', $this->line->fresh()->description);
    }

    #[DataProvider('unsafeRemote')]
    public function test_remote_financial_or_mapping_ambiguity_has_no_write(array $change): void
    {
        $this->client->remote = array_replace_recursive($this->client->remote, $change);
        self::assertFalse($this->inspect()['editable']);
        self::assertSame(0, $this->client->posts);
        self::assertSame(0, $this->db->table('clubora.contribution_bexio_adjustments')->count());
    }

    public static function unsafeRemote(): array
    {
        return [
            [['kb_item_status_id' => 8]], [['contact_id' => 999]], [['currency_id' => 999]], [['total_credit_vouchers' => '0.01']],
            [['total_taxes' => '0.01']], [['positions' => [['id' => 0]]]], [['positions' => [['discount_in_percent' => '1.00']]]],
            [['positions' => [['unit_price' => '299.99']]]], [['positions' => [['tax_value' => '8.1']]]],
            [['positions' => [['parent_id' => 2]]]], [['positions' => [['is_optional' => true]]]],
        ];
    }

    public function test_local_drift_and_connection_rotation_before_post_cannot_send(): void
    {
        $inspection = $this->inspect();
        $this->client->connection = hash('sha256', 'rotated');
        $this->denied(fn () => $this->prepare($inspection));
        self::assertSame(0, $this->client->posts);
        $this->client->connection = hash('sha256', 'synthetic connection');
        $row = $this->prepare();
        $this->db->table('clubora.invoice_lines')->where('id', 20)->update(['updated_at' => '2026-12-01T12:00:00']);
        $this->denied(fn () => $this->service->execute($this->actor, $this->tenant, $row->id));
        self::assertSame('conflict', $this->state($row->id));
        self::assertSame(0, $this->client->posts);
    }

    public function test_foreign_tenant_and_actor_cannot_inspect_or_execute_a_known_id(): void
    {
        $row = $this->prepare();
        $this->insert('tenants', ['id' => 2, 'name' => 'Foreign', 'tenant_id' => 2]);
        $this->insert('accounts', ['id' => 2, 'username' => 'other']);
        $this->denied(fn () => $this->service->execute(Account::findOrFail(2), $this->tenant, $row->id));
        $this->denied(fn () => $this->service->execute($this->actor, Tenant::findOrFail(2), $row->id));
        self::assertSame(0, $this->client->posts);
    }

    public function test_article_position_preserves_financial_fields_and_sends_article_id(): void
    {
        $this->db->table('clubora.invoice_lines')->where('id', 20)->update(['bexio_product_id' => 14]);
        $dispatch = $this->db->table('clubora.bexio_sandbox_dispatches')->first();
        $mapping = json_decode($dispatch->payload, true);
        $mapping['positions'][0]['type'] = 'KbPositionArticle';
        $mapping['positions'][0]['article_id'] = 14;
        $this->db->table('clubora.bexio_sandbox_dispatches')->where('id', 30)->update(['payload' => json_encode($mapping)]);
        $this->client->remote['positions'][0]['type'] = 'KbPositionArticle';
        $this->client->remote['positions'][0]['article_id'] = 14;
        $this->calc->product = 14;
        $row = $this->prepare();
        $this->service->execute($this->actor, $this->tenant, $row->id);
        self::assertSame('accepted', $this->state($row->id));
        self::assertSame(14, $this->client->lastPayload['article_id']);
        foreach (['amount', 'unit_id', 'account_id', 'tax_id', 'discount_in_percent', 'amount_reserved', 'amount_open', 'amount_completed'] as $field) {
            self::assertSame($this->client->remote['positions'][0][$field], $this->client->lastPayload[$field]);
        }
    }

    public function test_expired_inspection_and_modified_immutable_dispatch_cannot_prepare(): void
    {
        $inspection = $this->inspect();
        $proof = json_decode(Crypt::decryptString($inspection['proof']), true);
        $proof['expires_at'] = time() - 1;
        $inspection['proof'] = Crypt::encryptString(json_encode($proof));
        $this->denied(fn () => $this->prepare($inspection));
        $row = $this->prepare();
        $this->service->execute($this->actor,$this->tenant,$row->id);
        $this->db->table('clubora.bexio_sandbox_dispatches')->where('id',30)->update(['updated_at' => '2026-12-01T13:00:00']);
        self::assertFalse($this->inspect()['editable']);
        self::assertSame(1,$this->client->posts);
    }
}
