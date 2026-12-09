<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioDocumentClient;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\ContributionInvoiceAdjustmentService;
use App\ClubUnio\Services\ContributionInvoiceService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContributionInvoiceAdjustmentTest extends TestCase
{
    private $db;

    private Account $actor;

    private Tenant $tenant;

    private Invoice $invoice;

    private InvoiceLine $line;

    private ContributionInvoiceAdjustmentService $service;

    private array $remote;

    private int $reads = 0;

    private int $fakeHttpReads = 0;

    private string $connectionHash;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants' => 'name TEXT,slug TEXT',
            'accounts' => 'display_name TEXT,api_only INTEGER DEFAULT 0',
            'tenant_accounts' => 'account_id INTEGER,role TEXT,access_profile_id INTEGER',
            'account_roles' => 'code TEXT', 'access_profiles' => 'permissions TEXT',
            'members' => 'first_name TEXT,last_name TEXT,company TEXT,birth_date TEXT,gender_id INTEGER,honorary INTEGER DEFAULT 0,free_membership INTEGER DEFAULT 0,archived_at TEXT,exit_date TEXT,status_id INTEGER',
            'member_statuses' => 'ends_membership INTEGER DEFAULT 0',
            'seasons' => 'name TEXT', 'teams' => 'name TEXT',
            'team_seasons' => 'season_id INTEGER,team_id INTEGER,label TEXT',
            'team_players' => 'member_id INTEGER,team_season_id INTEGER,invoice_line_id INTEGER',
            'contribution_prices' => 'name TEXT,amount NUMERIC,bexio_article_id INTEGER',
            'contribution_rules' => 'season_id INTEGER,price_id INTEGER,gender_id INTEGER,year_from INTEGER,year_to INTEGER',
            'contribution_policies' => 'season_id INTEGER,basis TEXT,multiple_teams TEXT',
            'contribution_team_rates' => 'season_id INTEGER,team_season_id INTEGER,price_id INTEGER',
            'contribution_primary_teams' => 'member_id INTEGER,season_id INTEGER,team_season_id INTEGER',
            'families' => 'name TEXT', 'family_members' => 'member_id INTEGER,family_id INTEGER,discount NUMERIC',
            'invoices' => 'member_id INTEGER,season_id INTEGER,invoice_category_id INTEGER,workflow_status_id INTEGER,status_id INTEGER,notes TEXT,bexio_invoice_id TEXT,tax_mode TEXT DEFAULT \'exempt\',cash_rounding INTEGER DEFAULT 1,rounding_cents INTEGER DEFAULT 0',
            'invoice_lines' => 'invoice_id INTEGER,description TEXT,gross_amount NUMERIC,discount NUMERIC,net_amount NUMERIC,notes TEXT,contribution INTEGER,status_id INTEGER,bexio_product_id INTEGER,bexio_catalog_article_id INTEGER,bexio_catalog_tax_id INTEGER,tax_snapshot TEXT',
            'invoice_workflow_statuses' => 'code TEXT,name TEXT', 'invoice_line_statuses' => 'code TEXT,name TEXT',
            'invoice_categories' => 'code TEXT,name TEXT',
            'bexio_invoice_imports' => 'invoice_id INTEGER,provider_owned INTEGER,state TEXT,remote_id TEXT,observed_at TEXT',
            'bexio_balances' => 'object_type TEXT,object_id INTEGER,remote_status TEXT,paid_cents INTEGER,credit_cents INTEGER,observed_at TEXT',
            'bexio_sandbox_dispatches' => 'kind TEXT,invoice_id INTEGER,state TEXT,remote_id TEXT,connection_hash TEXT',
            'erpnext_invoice_transfers' => 'invoice_id INTEGER,state TEXT',
            'credit_notes' => 'invoice_id INTEGER,state TEXT', 'refunds' => 'invoice_id INTEGER,state TEXT',
            'customer_credit_allocations' => 'invoice_id INTEGER,amount_cents INTEGER',
            'sync_work_items' => 'operation TEXT,object_id INTEGER,state TEXT',
            'object_changes' => 'actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT',
        ] as $table => $fields) {
            $this->db->statement("CREATE TABLE clubora.$table(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,
                active INTEGER DEFAULT 1,revision INTEGER DEFAULT 1,legacy_id INTEGER,created_at TEXT,updated_at TEXT,$fields)");
        }
        $this->insert('tenants', ['id' => 1, 'name' => 'Own', 'slug' => 'own']);
        $this->insert('tenants', ['id' => 2, 'tenant_id' => 2, 'name' => 'Foreign']);
        $this->insert('accounts', ['id' => 1, 'display_name' => 'Synthetic']);
        $this->insert('tenant_accounts', ['account_id' => 1, 'role' => 'admin']);
        $this->insert('members', ['id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member', 'birth_date' => '2010-01-01', 'gender_id' => 1]);
        $this->insert('seasons', ['id' => 1, 'name' => '2026/27']);
        $this->insert('teams', ['id' => 1, 'name' => 'A']);
        $this->insert('team_seasons', ['id' => 1, 'team_id' => 1, 'season_id' => 1, 'label' => 'A 2026']);
        $this->insert('team_players', ['id' => 1, 'member_id' => 1, 'team_season_id' => 1, 'invoice_line_id' => 1]);
        $this->insert('contribution_prices', ['id' => 1, 'name' => 'Tariff', 'amount' => '250.00', 'bexio_article_id' => 501]);
        $this->insert('contribution_rules', ['id' => 1, 'season_id' => 1, 'price_id' => 1, 'gender_id' => 1, 'year_from' => 2010, 'year_to' => 2010]);
        $this->insert('families', ['id' => 1, 'name' => 'Synthetic']);
        $this->insert('family_members', ['member_id' => 1, 'family_id' => 1, 'discount' => '25.00']);
        foreach (['draft', 'released', 'cancelled'] as $offset => $code) {
            $this->insert('invoice_workflow_statuses', ['id' => $offset + 1, 'code' => $code]);
        }
        $this->insert('invoice_line_statuses', ['id' => 1, 'code' => 'P']);
        $this->insert('invoice_line_statuses', ['id' => 2, 'code' => 'Z']);
        $this->insert('invoice_categories', ['id' => 1, 'code' => 'contribution']);
        $this->insert('invoices', ['id' => 1, 'member_id' => 1, 'season_id' => 1, 'workflow_status_id' => 1, 'invoice_category_id' => 1, 'notes' => 'Keep header']);
        $this->insert('invoice_lines', ['id' => 1, 'invoice_id' => 1, 'description' => 'Keep contribution label', 'notes' => 'Keep contribution notes',
            'gross_amount' => '200.00', 'discount' => '0.00', 'net_amount' => '200.00', 'contribution' => true, 'status_id' => 1, 'bexio_product_id' => 501]);
        $this->insert('invoice_lines', ['id' => 2, 'invoice_id' => 1, 'description' => 'Foreign purpose position', 'notes' => 'Untouched',
            'gross_amount' => '10.03', 'discount' => '0.00', 'net_amount' => '10.03', 'contribution' => false, 'status_id' => 1]);
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->invoice = Invoice::findOrFail(1);
        $this->line = InvoiceLine::findOrFail(1);
        $this->service = app(ContributionInvoiceAdjustmentService::class);
        $this->connectionHash = str_repeat('a', 64);
        $this->mock(BexioSandboxFixtureService::class, fn ($mock) => $mock->shouldReceive('connectionHash')->andReturnUsing(fn () => $this->connectionHash));
        $this->remote = ['id' => 77, 'kb_item_status_id' => 7, 'updated_at' => '2026-12-01 10:00:00', 'total' => '200.00',
            'total_received_payments' => '0.00', 'total_credit_vouchers' => '0.00', 'total_remaining_payments' => '200.00',
            'positions' => [['id' => 101, 'type' => 'KbPositionCustom', 'text' => 'Synthetic', 'unit_price' => '200.00']]];
        $this->mock(BexioDocumentClient::class, function ($mock): void {
            $mock->shouldReceive('read')->andReturnUsing(function ($tenant, $kind, $id) {
                $this->assertSame(0, $this->db->transactionLevel());
                $this->assertSame(1, (int) $tenant->id);
                $this->assertSame('invoice', $kind);
                $this->assertSame('77', $id);
                $this->reads++;

                return $this->remote;
            });
        });
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        Queue::fake();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        if ($this->fakeHttpReads) {
            Http::assertSentCount($this->fakeHttpReads);
            $this->assertTrue(Http::recorded()->every(fn ($pair) => $pair[0]->method() === 'GET' && $pair[0]->url() === 'https://api.bexio.com/2.0/kb_invoice/77'));
        } else {
            Http::assertNothingSent();
        }
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
        if ($this->db->transactionLevel()) {
            $this->db->rollBack(0);
        }
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function insert(string $table, array $values): int
    {
        return $this->table($table)->insertGetId($values + ['tenant_id' => 1]);
    }

    private function table(string $name)
    {
        return $this->db->table('clubora.'.$name);
    }

    private function inspect(): array
    {
        return $this->service->inspect($this->actor, $this->tenant, $this->invoice, $this->line);
    }

    private function calculation(?int $primary = null): array
    {
        return app(ContributionInvoiceService::class)->preview($this->actor, $this->tenant, 1, 1, $primary)
            + ['confirmed' => true, 'decision_primary_team_id' => $primary];
    }

    private function apply(array $calculation, string $fingerprint): Invoice
    {
        return $this->service->apply($this->actor, $this->tenant, $this->invoice, $this->line, $calculation, $fingerprint);
    }

    private function rejects(callable $call, string $suffix): void
    {
        try {
            $call();
            $this->fail('Unsafe adjustment accepted');
        } catch (ValidationException $error) {
            $this->assertSame(trans('contribution_decisions.'.$suffix), $error->errors()['contribution'][0]);
        }
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => $this->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            ['invoices', 'invoice_lines', 'team_players', 'object_changes']);
    }

    private function remoteInvoice(): void
    {
        $this->table('invoices')->where('id', 1)->update(['bexio_invoice_id' => '77']);
        $this->insert('bexio_sandbox_dispatches', ['invoice_id' => 1, 'kind' => 'invoice', 'state' => 'accepted',
            'remote_id' => '77', 'connection_hash' => $this->connectionHash]);
    }

    public function test_inspection_is_stable_fresh_and_read_only(): void
    {
        $before = $this->snapshot();
        $a = $this->inspect();
        $this->assertTrue($a['editable']);
        $this->assertSame('local', $a['source']);
        $this->travel(1)->hours();
        $this->assertSame($a, $this->inspect());
        $this->travelBack();
        $this->assertSame($before, $this->snapshot());
        $this->assertNull($a['provider_editable']);
        $this->assertSame(0, $this->reads);
        $this->table('invoice_lines')->where('id', 2)->update(['notes' => 'Changed sibling']);
        $this->assertNotSame($a['fingerprint'], $this->inspect()['fingerprint']);
    }

    public function test_apply_updates_only_target_through_workflow_preserves_links_and_forwards_product(): void
    {
        $this->table('contribution_prices')->where('id', 1)->update(['bexio_article_id' => 502]);
        $other = (array) $this->table('invoice_lines')->where('id', 2)->first();
        $players = $this->table('team_players')->get()->toArray();
        $result = $this->apply($this->calculation(), $this->inspect()['fingerprint']);
        $this->assertSame(2, (int) $result->revision);
        $this->assertSame(2, (int) $result->rounding_cents);
        $this->assertSame('Keep header', $result->notes);
        $this->assertSame(1, (int) $result->workflow_status_id);
        $line = $this->line->fresh();
        $this->assertSame('250.0000', $line->gross_amount);
        $this->assertSame('25.0000', $line->discount);
        $this->assertSame('225.0000', $line->net_amount);
        $this->assertSame(502, (int) $line->bexio_product_id);
        $this->assertTrue($line->contribution);
        $this->assertSame('Keep contribution label', $line->description);
        $this->assertSame('Keep contribution notes', $line->notes);
        $this->assertSame($other, (array) $this->table('invoice_lines')->where('id', 2)->first());
        $this->assertEquals($players, $this->table('team_players')->get()->toArray());
        $this->assertSame(2, $this->table('object_changes')->count());
        $this->assertSame(0, $this->reads);
        $this->assertSame(0, $this->table('sync_work_items')->count());
    }

    public function test_confirmation_strictness_and_calculation_tampering_fail_without_mutation(): void
    {
        $before = $this->snapshot();
        $calc = $this->calculation();
        $fp = $this->inspect()['fingerprint'];
        foreach ([false, 'true', 1, null] as $confirmation) {
            $this->rejects(fn () => $this->apply(array_replace($calc, ['confirmed' => $confirmation]), $fp), 'adjustment_confirmation');
        }
        foreach (['member_id' => 2, 'season_id' => 2, 'gross_cents' => 1, 'discount_cents' => 0, 'net_cents' => 2, 'bexio_product_id' => 999] as $key => $value) {
            $this->rejects(fn () => $this->apply(array_replace($calc, [$key => $value]), $fp), 'adjustment_calculation');
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_stale_inspection_and_calculation_are_separate_checks_and_replay_is_rejected(): void
    {
        $calc = $this->calculation();
        $fp = $this->inspect()['fingerprint'];
        $this->table('invoice_lines')->where('id', 2)->update(['notes' => 'New foreign notes']);
        $this->rejects(fn () => $this->apply($calc, $fp), 'adjustment_changed');
        $fp = $this->inspect()['fingerprint'];
        $this->table('family_members')->update(['discount' => '30.00']);
        $this->rejects(fn () => $this->apply($calc, $fp), 'adjustment_calculation_changed');
        $calc = $this->calculation();
        $this->apply($calc, $fp);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($calc, $fp), 'adjustment_changed');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_nested_transaction_can_rollback_every_local_change(): void
    {
        $before = $this->snapshot();
        $calc = $this->calculation();
        $fp = $this->inspect()['fingerprint'];
        $this->db->beginTransaction();
        $this->apply($calc, $fp);
        $this->db->rollBack();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, $this->reads);
    }

    public static function blockedStates(): array
    {
        return [
            'inactive' => ['invoices', ['active' => false], 'adjustment_not_draft'],
            'legacy' => ['invoices', ['legacy_id' => 10], 'adjustment_not_draft'],
            'unknown legacy zero' => ['invoices', ['legacy_id' => 0], 'adjustment_not_draft'],
            'released' => ['invoices', ['workflow_status_id' => 2], 'adjustment_not_draft'],
            'cancelled' => ['invoices', ['workflow_status_id' => 3], 'adjustment_not_draft'],
            'unknown workflow' => ['invoices', ['workflow_status_id' => 999], 'adjustment_not_draft'],
            'financial status' => ['invoices', ['status_id' => 7], 'adjustment_financial_conflict'],
            'inactive line' => ['invoice_lines', ['active' => false], 'adjustment_position_conflict'],
            'not contribution' => ['invoice_lines', ['contribution' => false], 'adjustment_position_conflict'],
            'paid line' => ['invoice_lines', ['status_id' => 2], 'adjustment_position_conflict'],
            'unknown line status' => ['invoice_lines', ['status_id' => 999], 'adjustment_position_conflict'],
            'legacy line' => ['invoice_lines', ['legacy_id' => 9], 'adjustment_position_conflict'],
        ];
    }

    #[DataProvider('blockedStates')]
    public function test_noneditable_states_are_blocked(string $table, array $change, string $reason): void
    {
        $this->table($table)->where('id', 1)->update($change);
        $before = $this->snapshot();
        $inspection = $this->inspect();
        $this->assertFalse($inspection['editable']);
        $this->assertSame('contribution_decisions.'.$reason, $inspection['reason']);
        $this->rejects(fn () => $this->apply(['confirmed' => true], $inspection['fingerprint']), $reason);
        $this->assertSame($before, $this->snapshot());
    }

    public static function financialEvidence(): array
    {
        return [
            'import' => ['bexio_invoice_imports', ['invoice_id' => 1, 'provider_owned' => 1], 'adjustment_imported'],
            'import conflict' => ['bexio_invoice_imports', ['invoice_id' => 1, 'provider_owned' => 0], 'adjustment_financial_conflict'],
            'dispatch' => ['bexio_sandbox_dispatches', ['invoice_id' => 1, 'kind' => 'invoice', 'state' => 'uncertain'], 'adjustment_financial_conflict'],
            'erp' => ['erpnext_invoice_transfers', ['invoice_id' => 1, 'state' => 'accepted'], 'adjustment_financial_conflict'],
            'credit' => ['credit_notes', ['invoice_id' => 1], 'adjustment_financial_conflict'],
            'refund' => ['refunds', ['invoice_id' => 1], 'adjustment_financial_conflict'],
            'allocation' => ['customer_credit_allocations', ['invoice_id' => 1, 'amount_cents' => 1], 'adjustment_financial_conflict'],
            'partial payment' => ['bexio_balances', ['object_type' => 'invoice', 'object_id' => 1, 'paid_cents' => 100], 'adjustment_financial_conflict'],
            'work' => ['sync_work_items', ['object_id' => 1, 'operation' => 'invoice_transfer', 'state' => 'pending'], 'adjustment_financial_conflict'],
        ];
    }

    #[DataProvider('financialEvidence')]
    public function test_existing_financial_evidence_never_gets_replaced(string $table, array $row, string $reason): void
    {
        $this->insert($table, $row);
        $inspection = $this->inspect();
        $before = $this->snapshot();
        $this->assertFalse($inspection['editable']);
        $this->assertSame('contribution_decisions.'.$reason, $inspection['reason']);
        $this->rejects(fn () => $this->apply(['confirmed' => true], $inspection['fingerprint']), $reason);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_readonly_view_with_no_update_rights_is_blocked_and_read_cache_cannot_grant_stale_writes(): void
    {
        $this->table('tenant_accounts')->update(['role' => 'profile', 'access_profile_id' => 1]);
        $this->insert('account_roles', ['code' => 'profile']);
        $this->insert('access_profiles', ['id' => 1, 'permissions' => json_encode(['invoices.view', 'contributions.view'])]);
        $frame = ['account' => 1, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        request()->attributes->set(BackofficeReadContext::class, $frame);
        $result = $this->inspect();
        $this->assertFalse($result['editable']);
        $this->assertSame('contribution_decisions.adjustment_forbidden', $result['reason']);
        $this->assertSame($frame, request()->attributes->get(BackofficeReadContext::class));
        request()->attributes->remove(BackofficeReadContext::class);
        $this->table('access_profiles')->update(['permissions' => json_encode(['invoices.view', 'invoices.update', 'contributions.view', 'contributions.update'])]);
        $this->assertTrue($this->inspect()['editable']);
        $fp = $this->inspect()['fingerprint'];
        $calc = $this->calculation();
        $this->table('accounts')->where('id', 1)->update(['active' => false]);
        $this->rejects(fn () => $this->apply($calc, $fp), 'adjustment_forbidden');
    }

    public function test_scope_missing_schema_duplicates_and_wrong_player_binding_fail_closed(): void
    {
        $this->assertFalse($this->service->inspect($this->actor, Tenant::findOrFail(2), $this->invoice, $this->line)['editable']);
        $this->insert('invoice_lines', ['invoice_id' => 1, 'description' => 'Duplicate', 'gross_amount' => '1.00', 'discount' => '0.00',
            'net_amount' => '1.00', 'contribution' => true, 'status_id' => 1]);
        $this->assertSame('contribution_decisions.adjustment_duplicate', $this->inspect()['reason']);
        $this->table('invoice_lines')->where('id', 3)->delete();
        $this->table('team_players')->update(['invoice_line_id' => 2]);
        $this->assertSame('contribution_decisions.adjustment_position_conflict', $this->inspect()['reason']);
        $this->db->statement('DROP TABLE clubora.credit_notes');
        $this->assertSame('contribution_decisions.adjustment_unavailable', $this->inspect()['reason']);
    }

    public function test_explicit_primary_override_is_forwarded_after_main_persists_selection(): void
    {
        $this->table('members')->update(['birth_date' => null, 'gender_id' => null]);
        $this->insert('teams', ['id' => 2, 'name' => 'B']);
        $this->insert('team_seasons', ['id' => 2, 'team_id' => 2, 'season_id' => 1, 'label' => 'B']);
        $this->insert('team_players', ['member_id' => 1, 'team_season_id' => 2, 'invoice_line_id' => 1]);
        $this->insert('contribution_prices', ['id' => 2, 'name' => 'Expensive', 'amount' => '500.00', 'bexio_article_id' => 502]);
        $this->insert('contribution_policies', ['season_id' => 1, 'basis' => 'team', 'multiple_teams' => 'highest_contribution']);
        foreach ([1, 2] as $id) {
            $this->insert('contribution_team_rates', ['season_id' => 1, 'team_season_id' => $id, 'price_id' => $id]);
        }
        $calc = $this->calculation(1);
        $fp = $this->inspect()['fingerprint'];
        $this->insert('contribution_primary_teams', ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 1]);
        $this->apply($calc, $fp);
        $this->assertSame('225.0000', $this->line->fresh()->net_amount);
    }

    public function test_remote_draft_read_is_fresh_stable_but_not_a_write_capability(): void
    {
        $this->remoteInvoice();
        $a = $this->inspect();
        $this->assertFalse($a['editable']);
        $this->assertTrue($a['provider_editable']);
        $this->assertSame('contribution_decisions.adjustment_remote_unsupported', $a['reason']);
        $this->assertSame('bexio', $a['source']);
        $this->assertSame(1, $this->reads);
        $this->remote['checked_at'] = '2099-01-01';
        $this->remote['positions'][0]['checked_at'] = '2099-01-01';
        $this->travel(1)->hours();
        $b = $this->inspect();
        $this->travelBack();
        $this->assertSame($a, $b);
        $this->assertSame(2, $this->reads);
        $this->remote['updated_at'] = '2026-12-01 11:00:00';
        $this->assertNotSame($a['fingerprint'], $this->inspect()['fingerprint']);
        $before = $this->snapshot();
        $this->db->beginTransaction();
        $this->rejects(fn () => $this->apply(['confirmed' => true], $a['fingerprint']), 'adjustment_remote_unsupported');
        $this->db->rollBack();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(3, $this->reads);
    }

    public function test_remote_inspection_never_reaches_token_client_inside_transaction(): void
    {
        $this->remoteInvoice();
        $this->db->beginTransaction();
        $result = $this->inspect();
        $this->db->rollBack();
        $this->assertNull($result['provider_editable']);
        $this->assertFalse($result['editable']);
        $this->assertSame('contribution_decisions.adjustment_provider_outside_transaction', $result['provider_reason']);
        $this->assertSame(0, $this->reads);
    }

    public static function remoteStates(): array
    {
        return [
            'released' => [['kb_item_status_id' => 8], false], 'paid' => [['kb_item_status_id' => 9], false],
            'partial' => [['kb_item_status_id' => 16], false], 'cancelled' => [['kb_item_status_id' => 19], false],
            'overdue' => [['kb_item_status_id' => 31], false], 'unknown' => [['kb_item_status_id' => 999], null],
            'contradictory draft' => [['total_received_payments' => '1.00'], false],
            'invalid money' => [['total' => 'not-money'], false],
            'wrong identity' => [['id' => 88], null], 'malformed positions' => [['positions' => 'invalid'], null],
        ];
    }

    #[DataProvider('remoteStates')]
    public function test_remote_states_are_never_silently_assumed_editable(array $change, ?bool $editable): void
    {
        $this->remoteInvoice();
        $this->remote = array_replace($this->remote, $change);
        $result = $this->inspect();
        $this->assertSame($editable, $result['provider_editable']);
        $this->assertFalse($result['editable']);
    }

    public function test_real_existing_read_client_uses_only_fake_get_and_has_no_mutation_side_effect(): void
    {
        app()->forgetInstance(BexioDocumentClient::class);
        $this->mock(BexioConnectionService::class, fn ($mock) => $mock->shouldReceive('accessToken')->twice()->andReturn('synthetic-token'));
        $this->remoteInvoice();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->assertSame('GET', $request->method());
            $this->assertSame('https://api.bexio.com/2.0/kb_invoice/77', $request->url());
            $this->fakeHttpReads++;

            return Http::response($this->remote);
        });
        $before = $this->snapshot();
        $a = $this->inspect();
        $b = $this->inspect();
        $this->assertTrue($a['provider_editable']);
        $this->assertFalse($a['editable']);
        $this->assertSame($a, $b);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_remote_read_failure_is_unknown_and_never_logs_or_leaks_provider_details(): void
    {
        $this->remoteInvoice();
        $this->mock(BexioDocumentClient::class, fn ($mock) => $mock->shouldReceive('read')->andThrow(new \RuntimeException('private@example.invalid')));
        $result = $this->inspect();
        $this->assertFalse($result['editable']);
        $this->assertNull($result['provider_editable']);
        $this->assertNull($result['remote_status_version']);
        $this->assertStringNotContainsString('private@example.invalid', json_encode($result));
    }

    public function test_inclusive_tax_snapshots_and_other_positions_remain_unchanged(): void
    {
        $tax = ['remote_id' => 17, 'rate_basis_points' => 810, 'type' => 'sales_tax'];
        $this->table('invoices')->update(['tax_mode' => 'inclusive']);
        $this->table('invoice_lines')->update(['tax_snapshot' => json_encode($tax), 'bexio_catalog_tax_id' => 17]);
        $other = (array) $this->table('invoice_lines')->where('id', 2)->first();
        $this->apply($this->calculation(), $this->inspect()['fingerprint']);
        $this->assertSame($tax, $this->line->fresh()->tax_snapshot);
        $this->assertSame(17, (int) $this->line->fresh()->bexio_catalog_tax_id);
        $this->assertSame($other, (array) $this->table('invoice_lines')->where('id', 2)->first());
    }

    public function test_exemption_and_family_discount_caps_remain_server_calculated(): void
    {
        $this->table('members')->update(['free_membership' => true]);
        $calc = $this->calculation();
        $this->assertSame(25000, $calc['discount_cents']);
        $this->apply($calc, $this->inspect()['fingerprint']);
        $this->assertSame('0.0000', $this->line->fresh()->net_amount);
        $this->table('members')->update(['free_membership' => false]);
        $this->table('family_members')->update(['discount' => '500.00']);
        $calc = $this->calculation();
        $this->assertSame(25000, $calc['discount_cents']);
        $this->apply($calc, $this->inspect()['fingerprint']);
        $this->assertSame('0.0000', $this->line->fresh()->net_amount);
    }

    public function test_stale_catalog_product_mapping_is_never_silently_replaced(): void
    {
        $this->table('invoice_lines')->where('id', 1)->update(['bexio_catalog_article_id' => 99]);
        $this->table('contribution_prices')->update(['bexio_article_id' => 502]);
        $before = $this->snapshot();
        $this->rejects(fn () => $this->apply($this->calculation(), $this->inspect()['fingerprint']), 'adjustment_product_conflict');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_bad_unrelated_position_blocks_instead_of_repairing_foreign_purpose_data(): void
    {
        $this->table('invoice_lines')->where('id', 2)->update(['net_amount' => '1.00']);
        $this->assertSame('contribution_decisions.adjustment_position_conflict', $this->inspect()['reason']);
    }

    public function test_failure_after_business_workflow_rolls_back_its_line_rounding_revision_and_audit(): void
    {
        $before = $this->snapshot();
        $calc = $this->calculation();
        $fp = $this->inspect()['fingerprint'];
        $this->db->beforeExecuting(function ($sql, $bindings): void {
            if (str_starts_with($sql, 'insert into') && str_contains($sql, 'object_changes') && in_array('invoice_lines', $bindings, true)) {
                throw new \LogicException('Synthetic audit failure');
            }
        });
        try {
            $this->apply($calc, $fp);
            $this->fail('Expected rollback');
        } catch (\LogicException $error) {
            $this->assertSame('Synthetic audit failure', $error->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public static function unboundDispatches(): array
    {
        return ['other connection' => [['connection_hash' => 'old-connection']], 'not accepted' => [['state' => 'uncertain']],
            'wrong remote ID' => [['remote_id' => '88']], 'other tenant' => [['tenant_id' => 2]],
            'other invoice' => [['invoice_id' => 2]], 'other kind' => [['kind' => 'expense']]];
    }

    #[DataProvider('unboundDispatches')]
    public function test_unbound_remote_ids_never_trigger_a_get(array $change): void
    {
        $this->remoteInvoice();
        $this->table('bexio_sandbox_dispatches')->update($change);
        $result = $this->inspect();
        $this->assertFalse($result['editable']);
        $this->assertNull($result['provider_editable']);
        $this->assertSame('contribution_decisions.adjustment_provider_unbound', $result['provider_reason']);
        $this->assertSame(0, $this->reads);
    }

    public function test_missing_or_duplicate_owned_binding_cannot_be_promoted_to_provider_editable(): void
    {
        $this->table('invoices')->update(['bexio_invoice_id' => '77']);
        $this->assertNull($this->inspect()['provider_editable']);
        $this->assertSame(0, $this->reads);
        $this->remoteInvoice();
        $this->remoteInvoice();
        $this->assertNull($this->inspect()['provider_editable']);
        $this->assertSame(0, $this->reads);
    }

    public function test_connection_switch_during_get_discards_the_response_instead_of_trusting_same_id(): void
    {
        $this->remoteInvoice();
        $this->mock(BexioDocumentClient::class, function ($mock): void {
            $mock->shouldReceive('read')->once()->andReturnUsing(function () {
                $this->connectionHash = str_repeat('b', 64);

                return $this->remote;
            });
        });
        $result = $this->inspect();
        $this->assertNull($result['provider_editable']);
        $this->assertNull($result['remote_status_version']);
        $this->assertSame('contribution_decisions.adjustment_provider_unbound', $result['provider_reason']);
    }
}
