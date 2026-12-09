<?php

namespace Tests\Unit;

use App\ClubUnio\Models\{Account, Invoice, Tenant};
use App\ClubUnio\Services\{AdmissionContributionService, BexioConnectionService, BexioSandboxClient, BexioSandboxDispatchService, BexioSandboxFixtureService, ContributionInvoiceService, ErpNextClient, ErpNextConfiguration, ErpNextInvoiceTransferService, InvoiceWorkflowService};
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, Facade, Http};
use Illuminate\Translation\{ArrayLoader, Translator};
use Illuminate\Validation\{Factory as ValidatorFactory, ValidationException};
use Mockery;
use PHPUnit\Framework\TestCase;

/** No application bootstrap, environment files, provider credentials or external database connections. */
class AdmissionInvoiceSafetyTest extends TestCase
{
    private $previousApp;
    private $previousResolver;
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private AdmissionContributionService $fees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousApp = Container::getInstance();
        $this->previousResolver = Model::getConnectionResolver();
        $app = new Container;
        Container::setInstance($app); Facade::clearResolvedInstances(); Facade::setFacadeApplication($app);
        $app->instance('config', new Repository(['app' => ['key' => str_repeat('a', 32)]]));
        $app->instance('request', Request::create('/synthetic-finance-test', 'POST'));
        $loader = new ArrayLoader;
        foreach (['de', 'en'] as $locale) $loader->addMessages($locale, 'admission_contributions', require __DIR__.'/../../lang/'.$locale.'/admission_contributions.php');
        $translator = new Translator($loader, 'en');
        $app->instance('translator', $translator);
        $app->instance('validator', new ValidatorFactory($translator, $app));
        $app->instance('encrypter', new Encrypter(str_repeat('a', 32), 'AES-256-CBC'));
        $app->instance(Factory::class, (new Factory)->preventStrayRequests());
        $capsule = new Manager($app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'clubunio');
        $capsule->getDatabaseManager()->setDefaultConnection('clubunio');
        $capsule->bootEloquent(); $app->instance('db', $capsule->getDatabaseManager());
        Model::clearBootedModels();
        $this->db = $capsule->getConnection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false) { return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias)); }
        });
        foreach ([
            'tenants' => 'slug TEXT, accounting_provider TEXT',
            'accounts' => 'username TEXT, api_only BOOLEAN DEFAULT 0',
            'tenant_accounts' => 'account_id INTEGER, role TEXT, access_profile_id INTEGER',
            'members' => 'first_name TEXT, last_name TEXT, company TEXT, birth_date TEXT, gender_id INTEGER, honorary BOOLEAN DEFAULT 0, free_membership BOOLEAN DEFAULT 0, archived_at TEXT, exit_date TEXT, status_id INTEGER',
            'member_statuses' => 'ends_membership BOOLEAN',
            'seasons' => 'name TEXT, starts_on TEXT, ends_on TEXT',
            'registration_process_policies' => 'enabled BOOLEAN',
            'registration_processes' => 'registration_id INTEGER, member_id INTEGER, season_id INTEGER, stage TEXT, license_state TEXT, agreed_entry_on TEXT',
            'team_seasons' => 'season_id INTEGER',
            'team_players' => 'member_id INTEGER, team_season_id INTEGER, invoice_line_id INTEGER',
            'contribution_prices' => 'name TEXT, amount TEXT, bexio_article_id INTEGER',
            'contribution_rules' => 'season_id INTEGER, price_id INTEGER, gender_id INTEGER, year_from INTEGER, year_to INTEGER',
            'contribution_policies' => 'season_id INTEGER, basis TEXT, multiple_teams TEXT',
            'contribution_team_rates' => 'season_id INTEGER, team_season_id INTEGER, price_id INTEGER',
            'contribution_primary_teams' => 'season_id INTEGER, member_id INTEGER, team_season_id INTEGER',
            'families' => 'name TEXT',
            'family_members' => 'member_id INTEGER, family_id INTEGER, discount TEXT',
            'invoice_categories' => 'code TEXT',
            'invoice_workflow_statuses' => 'code TEXT',
            'invoice_line_statuses' => 'code TEXT',
            'invoices' => 'member_id INTEGER, season_id INTEGER, invoice_category_id INTEGER, workflow_status_id INTEGER, notes TEXT, legacy_id INTEGER, bexio_invoice_id TEXT, tax_mode TEXT DEFAULT \'exempt\', cash_rounding BOOLEAN DEFAULT 0, rounding_cents INTEGER DEFAULT 0',
            'invoice_lines' => 'invoice_id INTEGER, description TEXT, gross_amount TEXT, discount TEXT, net_amount TEXT, contribution BOOLEAN DEFAULT 0, status_id INTEGER, bexio_product_id INTEGER, notes TEXT, tax_snapshot TEXT',
            'object_changes' => 'actor_id INTEGER, object_type TEXT, object_id INTEGER, before_value TEXT, after_value TEXT',
            'erpnext_invoice_transfers' => 'invoice_id INTEGER, reference TEXT, remote_id TEXT, state TEXT, total_cents INTEGER',
            'bexio_sandbox_fixtures' => 'member_id INTEGER, supplier_id INTEGER, connection_hash TEXT',
            'bexio_sandbox_dispatches' => 'invoice_id INTEGER, kind TEXT, state TEXT, source_trial_id INTEGER, snapshot_hash TEXT, connection_hash TEXT, payload TEXT, reference TEXT',
        ] as $table => $columns) {
            $this->db->statement("CREATE TABLE clubora.$table (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, active BOOLEAN DEFAULT 1, revision INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT, $columns, UNIQUE(tenant_id,id))");
        }
        foreach (['2026_12_03_020010_admission_contributions.php', '2026_12_03_020020_admission_invoice_snapshots.php'] as $file) {
            $migration = require __DIR__.'/../../database/clubunio/'.$file;
            $sql = explode('CREATE FUNCTION', $migration->sql())[0];
            $sql = str_replace(['bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY', 'UNIQUE(tenant_id,id),'], ['integer PRIMARY KEY AUTOINCREMENT', ''], $sql);
            $this->db->unprepared(str_replace('REFERENCES clubora.', 'REFERENCES ', $sql));
        }
        foreach (['UPDATE', 'DELETE'] as $operation) $this->db->unprepared("CREATE TRIGGER clubora.snapshot_no_$operation BEFORE $operation ON admission_invoice_snapshots BEGIN SELECT RAISE(ABORT, 'immutable'); END");
        $this->insert('tenants', ['slug' => 'synthetic', 'accounting_provider' => 'bexio']);
        $this->insert('accounts', ['username' => 'synthetic@example.invalid']);
        $this->insert('tenant_accounts', ['account_id' => 1, 'role' => 'admin']);
        $this->insert('members', ['first_name' => 'Synthetic', 'last_name' => 'Member', 'birth_date' => '2000-01-01', 'gender_id' => 1]);
        $this->insert('seasons', ['name' => 'Synthetic season', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
        $this->insert('registration_process_policies', ['enabled' => 1]);
        $this->insert('registration_processes', ['registration_id' => 1, 'member_id' => 1, 'season_id' => 1, 'stage' => 'accepted', 'license_state' => 'confirmed', 'agreed_entry_on' => '2027-01-10']);
        $this->insert('team_seasons', ['season_id' => 1]);
        $this->insert('team_players', ['member_id' => 1, 'team_season_id' => 1]);
        $this->insert('contribution_prices', ['name' => 'Synthetic rate', 'amount' => '380.01']);
        $this->insert('contribution_rules', ['season_id' => 1, 'price_id' => 1, 'gender_id' => 1, 'year_from' => 1990, 'year_to' => 2010]);
        $this->insert('invoice_categories', ['code' => 'contribution']);
        $this->insert('invoice_line_statuses', ['code' => 'P']);
        $this->insert('invoice_workflow_statuses', ['code' => 'draft']);
        $this->insert('invoice_workflow_statuses', ['code' => 'released']);
        $this->tenant = Tenant::findOrFail(1); $this->actor = Account::findOrFail(1); $this->fees = app(AdmissionContributionService::class);
        $this->policy(0);
        $this->fees->approve($this->actor, $this->tenant, 1, ['revision' => 0, 'process_revision' => 1, 'mode' => 'standard', 'reason' => 'Synthetic reviewed contribution']);
    }

    protected function tearDown(): void
    {
        try { Http::assertNothingSent(); Mockery::close(); }
        finally {
            $this->db?->disconnect(); Model::clearBootedModels();
            if ($this->previousResolver) Model::setConnectionResolver($this->previousResolver); else Model::unsetConnectionResolver();
            Facade::clearResolvedInstances(); Facade::setFacadeApplication($this->previousApp); Container::setInstance($this->previousApp);
            parent::tearDown();
        }
    }

    private function insert(string $table, array $values): int { return $this->db->table('clubora.'.$table)->insertGetId($values + ['tenant_id' => 1]); }
    private function policy(int $revision, int $percent = 50): void { $this->fees->policy($this->actor, $this->tenant, ['season_id' => 1, 'revision' => $revision, 'reduced_from' => '2027-01-01', 'reduced_percent' => $percent, 'family_mode' => 'strongest']); }
    private function draft(): Invoice
    {
        $service = app(ContributionInvoiceService::class);
        $preview = $service->preview($this->actor, $this->tenant, 1, 1);
        return $service->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint']);
    }
    private function rejected(callable $run, string $key): void
    {
        try { $run(); $this->fail('Expected '.$key); }
        catch (ValidationException $e) { $this->assertSame(trans('admission_contributions.errors.'.$key), $e->errors()['contribution'][0]); }
    }

    public function test_noop_policy_preserves_revision_and_audit(): void
    {
        $count = $this->db->table('clubora.object_changes')->count(); $this->policy(1);
        $this->assertSame(1, $this->db->table('clubora.admission_contribution_policies')->value('revision'));
        $this->assertSame($count, $this->db->table('clubora.object_changes')->count());
    }

    public function test_policy_and_tariff_changes_preserve_draft_snapshot_release_and_replay(): void
    {
        $invoice = $this->draft(); $snapshot = $this->fees->invoiceSnapshot($this->tenant, $invoice);
        $this->policy(1, 75);
        $this->db->table('clubora.contribution_prices')->update(['amount' => '900.00']);
        $this->assertSame(2, $this->db->table('clubora.admission_contribution_policies')->value('revision'));
        $this->fees->assertInvoice($this->tenant, $invoice);
        $preview = app(ContributionInvoiceService::class)->preview($this->actor, $this->tenant, 1, 1);
        $this->assertSame(19001, $preview['net_cents']);
        $again = app(ContributionInvoiceService::class)->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint']);
        $this->assertSame($invoice->id, $again->id);
        $this->assertSame(1, $this->db->table('clubora.admission_invoice_snapshots')->count());
        $this->assertSame($snapshot, $this->fees->invoiceSnapshot($this->tenant, $invoice));
        $released = app(InvoiceWorkflowService::class)->change($this->actor, $this->tenant, $invoice->id, 1, 'release');
        $this->assertSame('released', $released->workflowStatus->code);
    }

    public function test_manual_amount_change_cannot_release_or_pass_send_guard(): void
    {
        $invoice = $this->draft(); $workflow = app(InvoiceWorkflowService::class);
        $invoice = $workflow->change($this->actor, $this->tenant, $invoice->id, 1, 'line', ['line_id' => $invoice->activeLines()->sole()->id, 'description' => 'Synthetic contribution', 'gross_amount' => '380.01', 'discount' => '0']);
        $this->rejected(fn () => $workflow->change($this->actor, $this->tenant, $invoice->id, 2, 'release'), 'snapshot_mismatch');
        $this->rejected(fn () => $this->fees->assertInvoice($this->tenant, $invoice), 'snapshot_mismatch');
        $this->assertSame('draft', $invoice->fresh()->workflowStatus->code);
    }

    public function test_removed_flag_line_and_changed_invoice_identity_cannot_hide_snapshot(): void
    {
        $invoice = $this->draft(); $line = $invoice->activeLines()->sole();
        foreach ([['contribution' => 0], ['active' => 0]] as $change) {
            $this->db->table('clubora.invoice_lines')->where('id', $line->id)->update($change);
            $this->rejected(fn () => $this->fees->assertInvoice($this->tenant, $invoice), 'snapshot_mismatch');
            $this->db->table('clubora.invoice_lines')->where('id', $line->id)->update(['active' => 1, 'contribution' => 1]);
        }
        $invoice->season_id = null;
        $this->rejected(fn () => $this->fees->assertInvoice($this->tenant, $invoice), 'snapshot_mismatch');
    }

    public function test_live_licence_still_blocks_frozen_invoice(): void
    {
        $invoice = $this->draft(); $this->policy(1, 75);
        $this->db->table('clubora.registration_processes')->update(['license_state' => 'needs_info']);
        $this->rejected(fn () => $this->fees->assertInvoice($this->tenant, $invoice), 'license_pending');
    }

    public function test_original_pilot_creation_evidence_is_used_without_recalculation(): void
    {
        $invoice = $this->draft();
        $this->db->statement('DROP TRIGGER clubora.snapshot_no_DELETE');
        $this->db->table('clubora.admission_invoice_snapshots')->delete();
        $this->policy(1, 75);
        $this->fees->assertInvoice($this->tenant, $invoice);
        $this->assertSame(19001, $this->fees->invoiceSnapshot($this->tenant, $invoice)['calculation']['net_cents']);
        $this->assertSame(0, $this->db->table('clubora.admission_invoice_snapshots')->count());
    }

    public function test_historical_unmanaged_invoice_is_not_snapshotted_or_recalculated(): void
    {
        $this->db->table('clubora.registration_processes')->delete();
        $id = $this->insert('invoices', ['member_id' => 1, 'season_id' => 1, 'workflow_status_id' => 1]);
        $this->insert('invoice_lines', ['invoice_id' => $id, 'contribution' => 1, 'gross_amount' => '300', 'discount' => '0', 'net_amount' => '300']);
        $invoice = Invoice::findOrFail($id); $this->fees->assertInvoice($this->tenant, $invoice);
        $this->assertNull($this->fees->invoiceSnapshot($this->tenant, $invoice));
        $this->assertSame(0, $this->db->table('clubora.admission_invoice_snapshots')->count());
    }

    public function test_snapshot_cannot_be_updated_or_deleted(): void
    {
        $this->draft();
        foreach (['update', 'delete'] as $operation) {
            try {
                $query = $this->db->table('clubora.admission_invoice_snapshots');
                if ($operation === 'update') $query->update(['calculation_encrypted' => 'tampered']); else $query->delete();
                $this->fail('Snapshot mutated');
            } catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('immutable', $e->getMessage()); }
        }
        $this->assertSame(1, $this->db->table('clubora.admission_invoice_snapshots')->count());
    }

    public function test_lower_bexio_send_blocks_direct_dispatch_and_replay_before_provider_access(): void
    {
        $invoice = $this->draft();
        $this->insert('bexio_sandbox_fixtures', ['member_id' => 1, 'supplier_id' => 1, 'connection_hash' => 'synthetic']);
        app()->instance(BexioSandboxFixtureService::class, Mockery::mock(BexioSandboxFixtureService::class)->shouldReceive('connectionHash')->andReturn('synthetic')->getMock());
        app()->instance(BexioConnectionService::class, Mockery::mock(BexioConnectionService::class)->shouldNotReceive('accessToken')->getMock());
        app()->instance(BexioSandboxClient::class, Mockery::mock(BexioSandboxClient::class)->shouldNotReceive('send', 'verify', 'get')->getMock());
        $hash = hash('sha256', json_encode([$invoice->getAttributes(), $invoice->lines()->orderBy('id')->get()->map->getAttributes()->all()], JSON_THROW_ON_ERROR));
        $id = $this->insert('bexio_sandbox_dispatches', ['invoice_id' => $invoice->id, 'kind' => 'invoice', 'state' => 'ready', 'connection_hash' => 'synthetic', 'snapshot_hash' => $hash, 'payload' => '{}']);
        $this->db->table('clubora.registration_processes')->update(['license_state' => 'needs_info']);
        foreach ([1, 2] as $attempt) $this->rejected(fn () => app(BexioSandboxDispatchService::class)->send($this->actor, $this->tenant, $id), 'license_pending');
        $this->assertSame('ready', $this->db->table('clubora.bexio_sandbox_dispatches')->where('id', $id)->value('state'));
    }

    public function test_erpnext_rechecks_in_create_transaction_after_preflight_commit(): void
    {
        $invoice = $this->draft();
        $this->db->table('clubora.tenants')->update(['accounting_provider' => 'erpnext']);
        $this->insert('erpnext_invoice_transfers', ['invoice_id' => $invoice->id, 'reference' => 'synthetic', 'state' => 'pending', 'total_cents' => 19001]);
        $checks = 0;
        $real = $this->fees;
        $guard = Mockery::mock(AdmissionContributionService::class);
        $guard->shouldReceive('assertInvoice')->twice()->andReturnUsing(function ($tenant, $current) use (&$checks, $real) {
            ++$checks;
            $real->assertInvoice($tenant, $current);
            if ($checks === 1) $this->db->table('clubora.registration_processes')->update(['license_state' => 'needs_info']);
        });
        app()->instance(AdmissionContributionService::class, $guard);
        $client = Mockery::mock(ErpNextClient::class)->shouldNotReceive('find', 'get', 'create')->getMock();
        $configuration = Mockery::mock(ErpNextConfiguration::class)->shouldNotReceive('verifiedConnection')->getMock();
        $service = new ErpNextInvoiceTransferService($configuration, $client);
        $this->rejected(fn () => $service->transfer($this->actor, $this->tenant, $invoice->id, 1), 'license_pending');
        $this->assertSame(2, $checks);
    }
}
