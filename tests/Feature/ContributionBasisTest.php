<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\ContributionPolicy;
use App\ClubUnio\Models\ContributionPrice;
use App\ClubUnio\Models\ContributionPrimaryTeam;
use App\ClubUnio\Models\ContributionTeamRate;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Resources\ContributionBasisActions;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\ContributionBatchService;
use App\ClubUnio\Services\ContributionInvoiceService;
use App\ClubUnio\Services\ContributionPolicyService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContributionBasisTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private Member $member;

    private ContributionInvoiceService $invoices;

    private ContributionPolicyService $policies;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants' => 'slug TEXT, name TEXT',
            'accounts' => 'username TEXT, display_name TEXT, password TEXT, api_only INTEGER DEFAULT 0',
            'tenant_accounts' => 'account_id INTEGER, role TEXT, access_profile_id INTEGER',
            'account_roles' => 'code TEXT',
            'access_profiles' => 'name TEXT, permissions TEXT',
            'members' => 'first_name TEXT, last_name TEXT, company TEXT, member_number INTEGER, legacy_id INTEGER, birth_date TEXT, gender_id INTEGER, honorary INTEGER DEFAULT 0, free_membership INTEGER DEFAULT 0, archived_at TEXT, exit_date TEXT, status_id INTEGER',
            'member_statuses' => 'ends_membership INTEGER DEFAULT 0',
            'seasons' => 'name TEXT',
            'teams' => 'name TEXT',
            'team_seasons' => 'team_id INTEGER, season_id INTEGER, label TEXT',
            'team_players' => 'member_id INTEGER, team_season_id INTEGER, invoice_line_id INTEGER',
            'genders' => 'name TEXT',
            'contribution_prices' => 'name TEXT, amount NUMERIC, bexio_article_id INTEGER',
            'contribution_rules' => 'season_id INTEGER, price_id INTEGER, gender_id INTEGER, year_from INTEGER, year_to INTEGER',
            'contribution_policies' => 'season_id INTEGER, basis TEXT, multiple_teams TEXT, UNIQUE(tenant_id,season_id)',
            'contribution_team_rates' => 'season_id INTEGER, team_season_id INTEGER, price_id INTEGER, UNIQUE(tenant_id,season_id,team_season_id)',
            'contribution_primary_teams' => 'season_id INTEGER, member_id INTEGER, team_season_id INTEGER, UNIQUE(tenant_id,season_id,member_id)',
            'families' => 'name TEXT',
            'family_members' => 'member_id INTEGER, family_id INTEGER, discount NUMERIC',
            'invoices' => 'member_id INTEGER, season_id INTEGER, invoice_category_id INTEGER, workflow_status_id INTEGER',
            'invoice_lines' => 'invoice_id INTEGER, description TEXT, gross_amount NUMERIC, discount NUMERIC, net_amount NUMERIC, contribution INTEGER, status_id INTEGER, bexio_product_id INTEGER',
            'invoice_categories' => 'name TEXT, code TEXT',
            'invoice_workflow_statuses' => 'name TEXT, code TEXT',
            'invoice_line_statuses' => 'name TEXT, code TEXT',
            'object_changes' => 'actor_id INTEGER, object_type TEXT, object_id INTEGER, before_value TEXT, after_value TEXT',
        ] as $table => $fields) {
            $active = $table === 'members' ? '' : 'active INTEGER DEFAULT 1,';
            $this->db->statement("CREATE TABLE clubora.$table (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER,
                $active revision INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT, $fields)");
        }
        $this->insert('tenants', ['id' => 1, 'name' => 'Own', 'slug' => 'own']);
        $this->insert('tenants', ['id' => 2, 'name' => 'Other', 'slug' => 'other']);
        $this->insert('accounts', ['id' => 1, 'username' => 'synthetic', 'display_name' => 'Synthetic']);
        $this->insert('tenant_accounts', ['account_id' => 1, 'role' => 'admin']);
        $this->insert('members', ['id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member', 'birth_date' => '2010-01-01', 'gender_id' => 1]);
        $this->insert('members', ['id' => 2, 'tenant_id' => 2, 'first_name' => 'Foreign']);
        $this->insert('genders', ['id' => 1, 'name' => 'Fixture']);
        $this->insert('seasons', ['id' => 1, 'name' => '2026/27']);
        $this->insert('seasons', ['id' => 2, 'name' => '2027/28']);
        $this->insert('seasons', ['id' => 3, 'tenant_id' => 2, 'name' => 'Foreign']);
        $this->insert('teams', ['id' => 1, 'name' => 'A']);
        $this->insert('teams', ['id' => 2, 'name' => 'B']);
        $this->insert('team_seasons', ['id' => 1, 'season_id' => 1, 'team_id' => 1, 'label' => 'A 2026']);
        $this->insert('team_seasons', ['id' => 2, 'season_id' => 1, 'team_id' => 2, 'label' => 'B 2026']);
        $this->insert('team_seasons', ['id' => 3, 'season_id' => 2, 'team_id' => 1, 'label' => 'A 2027']);
        $this->insert('team_players', ['member_id' => 1, 'team_season_id' => 1]);
        $this->insert('contribution_prices', ['id' => 1, 'name' => 'A tariff', 'amount' => '250.0050', 'bexio_article_id' => 501]);
        $this->insert('contribution_prices', ['id' => 2, 'name' => 'B tariff', 'amount' => '400.0000', 'bexio_article_id' => 502]);
        $this->insert('contribution_rules', ['id' => 1, 'season_id' => 1, 'price_id' => 1, 'gender_id' => 1, 'year_from' => 2010, 'year_to' => 2010]);
        $this->insert('invoice_line_statuses', ['name' => 'Pending', 'code' => 'P']);
        $this->insert('invoice_workflow_statuses', ['name' => 'Draft', 'code' => 'draft']);
        $this->insert('invoice_categories', ['name' => 'Contribution', 'code' => 'contribution']);
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->member = Member::findOrFail(1);
        $this->invoices = app(ContributionInvoiceService::class);
        $this->policies = app(ContributionPolicyService::class);
        app()->setLocale('de');
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            Http::assertNothingSent();
            Mail::assertNothingSent();
            Mail::assertNothingQueued();
            DB::purge('clubunio');
        }
        parent::tearDown();
    }

    private function insert(string $table, array $data): int
    {
        return $this->db->table('clubora.'.$table)->insertGetId($data + ['tenant_id' => 1]);
    }

    private function policy(?string $multiple = null, string $basis = 'team'): ContributionPolicy
    {
        $old = ContributionPolicy::where('tenant_id', 1)->where('season_id', 1)->first();

        return $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $old?->id,
            ['season_id' => 1, 'basis' => $basis, 'multiple_teams' => $multiple, 'active' => true, 'revision' => $old?->revision]);
    }

    private function rate(int $team = 1, int $price = 1): ContributionTeamRate
    {
        return $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, null,
            ['season_id' => 1, 'team_season_id' => $team, 'price_id' => $price, 'active' => true]);
    }

    private function preview(): array
    {
        return $this->invoices->preview($this->actor, $this->tenant, 1, 1);
    }

    public function test_explicit_dialog_team_choice_is_a_read_only_member_override(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $audits = $this->db->table('clubora.object_changes')->count();

        $this->assertSame(40000, $this->preview()['net_cents']);
        $chosen = $this->invoices->preview($this->actor, $this->tenant, 1, 1, 1);
        $this->assertSame(25001, $chosen['net_cents']);
        $this->assertSame(1, $chosen['contribution_basis']['team_season_id']);
        $this->assertSame('highest_contribution', ContributionPolicy::where('tenant_id', 1)->first()->multiple_teams);
        $this->assertSame(0, $this->db->table('clubora.contribution_primary_teams')->count());
        $this->assertSame($audits, $this->db->table('clubora.object_changes')->count());
        $invoice = $this->invoices->create($this->actor, $this->tenant, 1, 1, $chosen['fingerprint'], 1);
        $this->assertSame('250.0100', $invoice->lines()->first()->net_amount);
        $this->assertSame($invoice->id, $this->invoices->create($this->actor, $this->tenant, 1, 1, $chosen['fingerprint'], 1)->id);
        $this->assertSame(1, $this->db->table('clubora.invoices')->count());
    }

    public function test_dialog_team_override_rejects_non_roster_team_and_year_mode(): void
    {
        $this->reject(fn () => $this->invoices->preview($this->actor, $this->tenant, 1, 1, 1));
        $this->policy('primary_team');
        $this->rate();
        $this->reject(fn () => $this->invoices->preview($this->actor, $this->tenant, 1, 1, 2));
        $this->reject(fn () => $this->invoices->preview($this->actor, $this->tenant, 1, 1, 3));
        $this->assertSame(0, $this->db->table('clubora.invoices')->count());
    }

    private function reject(callable $run, string $class = ValidationException::class): \Throwable
    {
        try {
            $run();
        } catch (\Throwable $error) {
            $this->assertInstanceOf($class, $error);

            return $error;
        }
        $this->fail('Expected '.$class);
    }

    private function secondTeam(): void
    {
        $this->insert('team_players', ['member_id' => 1, 'team_season_id' => 2]);
    }

    public function test_implicit_and_explicit_birth_year_preserve_the_original_result_and_fingerprint(): void
    {
        $expected = ['member_id' => 1, 'member' => $this->member->display_name, 'season_id' => 1, 'season' => '2026/27',
            'rule_id' => 1, 'price_id' => 1, 'price' => 'A tariff', 'gross_cents' => 25001, 'discount_cents' => 0,
            'net_cents' => 25001, 'discount_reason' => 'Familienrabatt', 'bexio_product_id' => 501, 'existing_invoice_id' => null];
        $expected['fingerprint'] = hash('sha256', json_encode($expected, JSON_THROW_ON_ERROR));
        $this->assertSame($expected, $this->preview());
        $this->policy(null, 'birth_year');
        $this->assertSame($expected, $this->preview());
        $this->assertSame([$expected], $this->invoices->previewMany($this->actor, $this->tenant, 1, [1]));
    }

    public function test_birth_year_still_requires_gender_birth_and_one_nonoverlapping_rule(): void
    {
        foreach ([['gender_id' => null], ['gender_id' => 1, 'birth_date' => null], ['birth_date' => '2011-01-01']] as $change) {
            $this->member->forceFill($change)->save();
            $this->reject(fn () => $this->preview());
        }
        $this->member->forceFill(['birth_date' => '2010-01-01'])->save();
        $this->insert('contribution_rules', ['season_id' => 1, 'price_id' => 1, 'gender_id' => 1, 'year_from' => 2009, 'year_to' => 2011]);
        $this->reject(fn () => $this->preview());
    }

    public function test_team_mode_requires_no_demographics_and_keeps_rounding_family_and_product(): void
    {
        $this->policy();
        $this->rate();
        $this->member->forceFill(['birth_date' => null, 'gender_id' => null])->save();
        $family = $this->insert('families', ['name' => 'Family']);
        $this->insert('family_members', ['member_id' => 1, 'family_id' => $family, 'discount' => '20.0050']);
        $preview = $this->preview();
        $this->assertSame([25001, 2001, 23000, 501], array_map(fn ($k) => $preview[$k], ['gross_cents', 'discount_cents', 'net_cents', 'bexio_product_id']));
        $this->assertNull($preview['rule_id']);
        $this->assertSame('team', $preview['contribution_basis']['basis']);
        $this->assertSame([$preview], $this->invoices->previewMany($this->actor, $this->tenant, 1, [1]));
    }

    public function test_exemptions_and_discount_cap_are_unchanged_in_team_mode(): void
    {
        $this->policy();
        $this->rate();
        foreach (['honorary', 'free_membership'] as $flag) {
            $this->member->forceFill(['honorary' => false, 'free_membership' => false, $flag => true])->save();
            $this->assertSame(0, $this->preview()['net_cents']);
        }
        $this->member->forceFill(['honorary' => false, 'free_membership' => false])->save();
        $family = $this->insert('families', ['name' => 'Family']);
        $this->insert('family_members', ['member_id' => 1, 'family_id' => $family, 'discount' => 999]);
        $this->assertSame(25001, $this->preview()['discount_cents']);
        $this->assertSame(0, $this->preview()['net_cents']);
        $this->insert('family_members', ['member_id' => 1, 'family_id' => $family, 'discount' => 1]);
        $this->reject(fn () => $this->preview());
    }

    public function test_multiple_teams_without_explicit_rule_stop_single_and_batch_without_writes(): void
    {
        $this->policy();
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $error = $this->reject(fn () => $this->preview());
        $batch = app(ContributionBatchService::class)->preview($this->actor, $this->tenant, 1);
        $this->assertSame($error->errors()['contribution'][0], $batch['rows'][0]['error']);
        app(ContributionBatchService::class)->create($this->actor, $this->tenant, $batch);
        $this->assertSame(0, Invoice::count());
    }

    public function test_highest_tariff_selects_one_line_and_links_every_assignment_idempotently(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $preview = $this->preview();
        $this->assertSame(40000, $preview['net_cents']);
        $this->assertSame(2, $preview['contribution_basis']['team_season_id']);
        $invoice = $this->invoices->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint']);
        $line = $invoice->activeLines()->sole();
        $this->assertSame('400.0000', $line->net_amount);
        $this->assertSame(502, $line->bexio_product_id);
        $this->assertSame(2, $this->db->table('clubora.team_players')->where('invoice_line_id', $line->id)->count());
        $this->assertSame($invoice->id, $this->invoices->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint'])->id);
        $this->assertSame(1, Invoice::count());
        $audit = json_decode($this->db->table('clubora.object_changes')->where('object_type', 'invoices')->value('after_value'), true);
        $this->assertSame($preview, $audit['calculation']);
    }

    public function test_highest_tariff_ties_are_stable_and_not_double_billed(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        ContributionPrice::whereKey(2)->update(['amount' => '250.0050']);
        $this->assertSame(1, $this->preview()['contribution_basis']['team_season_id']);
        $this->assertSame(501, $this->preview()['bexio_product_id']);
    }

    public function test_primary_team_wins_over_higher_tariff_and_missing_primary_stops(): void
    {
        $this->policy('primary_team');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $this->reject(fn () => $this->preview());
        $primary = $this->policies->save($this->actor, $this->tenant, ContributionPrimaryTeam::class, null,
            ['member_id' => 1, 'season_id' => 1, 'team_season_id' => 1, 'active' => true]);
        $this->assertSame(25001, $this->preview()['gross_cents']);
        $this->assertSame($primary->id, $this->preview()['contribution_basis']['primary_id']);
        $this->db->table('clubora.team_players')->where('team_season_id', 1)->update(['active' => false]);
        $this->secondTeam(); // Duplicate assignments in the same team do not make multiple teams.
        $this->assertSame(40000, $this->preview()['gross_cents']);
        $this->db->table('clubora.team_players')->where('team_season_id', 1)->update(['active' => true]);
        ContributionPrimaryTeam::whereKey($primary->id)->update(['active' => false]);
        $this->reject(fn () => $this->preview());
    }

    public function test_missing_or_inactive_team_tariffs_and_prices_stop_the_preview(): void
    {
        $this->policy('highest_contribution');
        $this->reject(fn () => $this->preview());
        $rate = $this->rate();
        ContributionTeamRate::whereKey($rate->id)->update(['active' => false]);
        $this->reject(fn () => $this->preview());
        ContributionTeamRate::whereKey($rate->id)->update(['active' => true]);
        ContributionPrice::whereKey(1)->update(['active' => false]);
        $this->reject(fn () => $this->preview());
        ContributionPrice::whereKey(1)->update(['active' => true]);
        $this->secondTeam();
        $this->reject(fn () => $this->preview());
    }

    public function test_policy_rate_price_and_roster_changes_invalidate_fingerprints_before_writes(): void
    {
        $this->policy('highest_contribution');
        $rate = $this->rate();
        $this->rate(2, 2);
        foreach ([
            fn () => ContributionTeamRate::whereKey($rate->id)->increment('revision'),
            fn () => ContributionPrice::whereKey(1)->update(['amount' => 250.01]),
            fn () => $this->policy('highest_contribution'),
            fn () => $this->secondTeam(),
            fn () => $this->policy(null, 'birth_year'),
        ] as $change) {
            $before = $this->preview();
            $change();
            $this->assertNotSame($before['fingerprint'], $this->preview()['fingerprint']);
            $this->reject(fn () => $this->invoices->create($this->actor, $this->tenant, 1, 1, $before['fingerprint']));
            $this->assertSame(0, Invoice::count());
        }
    }

    public function test_existing_invoices_are_never_repriced_when_the_strategy_changes(): void
    {
        $before = $this->preview();
        $invoice = $this->invoices->create($this->actor, $this->tenant, 1, 1, $before['fingerprint']);
        $line = $invoice->activeLines()->sole()->getAttributes();
        $this->policy();
        $this->rate(1, 2);
        $this->assertSame($invoice->id, $this->preview()['existing_invoice_id']);
        $this->assertSame($invoice->id, $this->invoices->create($this->actor, $this->tenant, 1, 1, $before['fingerprint'])->id);
        $this->assertSame($line, $invoice->activeLines()->sole()->getAttributes());
    }

    public function test_existing_duplicate_and_conflicting_player_invoice_guards_remain(): void
    {
        $this->policy();
        $this->rate();
        $this->db->table('clubora.team_players')->update(['invoice_line_id' => 987]);
        $this->reject(fn () => $this->preview());
        $this->db->table('clubora.team_players')->update(['invoice_line_id' => null]);
        $invoice = $this->invoices->create($this->actor, $this->tenant, 1, 1, $this->preview()['fingerprint']);
        $this->insert('invoice_lines', ['invoice_id' => $invoice->id, 'contribution' => true]);
        $this->reject(fn () => $this->preview());
    }

    public function test_policy_writes_are_revision_protected_unique_and_audited(): void
    {
        $policy = $this->policy();
        $input = ['season_id' => 1, 'basis' => 'birth_year', 'multiple_teams' => null, 'active' => true, 'revision' => 1];
        $updated = $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $input);
        $this->assertSame(2, $updated->revision);
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $input));
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, null, $input));
        $this->assertSame(2, $this->db->table('clubora.object_changes')->where('object_type', 'contribution_policies')->count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_cross_tenant_cross_season_and_protected_inputs_cannot_be_saved(): void
    {
        $base = ['season_id' => 1, 'team_season_id' => 1, 'price_id' => 1, 'active' => true];
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, null, array_replace($base, ['season_id' => 3])));
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, null, array_replace($base, ['team_season_id' => 3])), ModelNotFoundException::class);
        $this->insert('contribution_prices', ['id' => 3, 'tenant_id' => 2, 'name' => 'Foreign', 'amount' => 1]);
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, null, array_replace($base, ['price_id' => 3])));
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, null, $base + ['tenant_id' => 2]));
        $rate = $this->rate();
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionTeamRate::class, $rate->id, array_replace($base, ['season_id' => 2, 'revision' => 1])));
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPrimaryTeam::class, null,
            ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 2, 'active' => true]));
        $this->assertSame(0, ContributionPrimaryTeam::count());
    }

    public function test_policy_is_scoped_by_both_tenant_and_season_and_inactive_means_legacy(): void
    {
        $baseline = $this->preview();
        $this->insert('contribution_policies', ['tenant_id' => 2, 'season_id' => 1, 'basis' => 'team']);
        $this->insert('contribution_policies', ['season_id' => 2, 'basis' => 'team']);
        $this->assertSame($baseline, $this->preview());
        $policy = $this->policy();
        ContributionPolicy::whereKey($policy->id)->update(['active' => false]);
        $this->assertSame($baseline, $this->preview());
        $this->reject(fn () => $this->invoices->previewMany($this->actor, $this->tenant, 1, [2]), ModelNotFoundException::class);
        $this->reject(fn () => $this->invoices->preview($this->actor, $this->tenant, 1, 3), ModelNotFoundException::class);
    }

    public function test_batch_rechecks_configuration_and_permission_and_retains_the_25_row_limit(): void
    {
        $this->policy();
        $this->rate();
        $batch = app(ContributionBatchService::class)->preview($this->actor, $this->tenant, 1);
        ContributionPrice::whereKey(1)->update(['amount' => 500]);
        $result = app(ContributionBatchService::class)->create($this->actor, $this->tenant, $batch);
        $this->assertArrayNotHasKey('invoice_id', $result[0]);
        $this->assertSame(0, Invoice::count());
        $this->reject(fn () => $this->invoices->previewMany($this->actor, $this->tenant, 1, array_fill(0, 26, 1)), HttpException::class);
        $this->db->table('clubora.tenant_accounts')->update(['role' => 'trainer']);
        $this->reject(fn () => app(ContributionBatchService::class)->create($this->actor, $this->tenant, $batch), HttpException::class);
        $this->reject(fn () => $this->policy(), HttpException::class);
    }

    public function test_disabled_actor_cannot_mutate_even_with_stale_actor_instance(): void
    {
        Account::whereKey(1)->update(['active' => false]);
        $this->reject(fn () => $this->policy(), HttpException::class);
        $this->assertSame(0, ContributionPolicy::count());
    }

    public function test_fingerprints_and_lookups_remain_language_independent_and_errors_translate(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $german = $this->preview();
        app()->setLocale('en');
        $this->assertSame($german, $this->preview());
        $this->secondTeam();
        $error = $this->reject(fn () => $this->preview());
        $this->assertSame(trans('contribution_basis.rate_missing'), $error->errors()['contribution'][0]);
        $this->assertStringContainsString('team tariff', $error->errors()['contribution'][0]);
    }

    public function test_team_batch_fetches_shared_configuration_once_not_per_member(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->db->enableQueryLog();
        $this->db->flushQueryLog();
        $this->assertSame([$this->preview()], $this->invoices->previewMany($this->actor, $this->tenant, 1, [1]));
        $this->db->flushQueryLog();
        $this->invoices->previewMany($this->actor, $this->tenant, 1, [1]);
        foreach (['contribution_policies', 'contribution_team_rates', 'contribution_prices', 'contribution_primary_teams', 'team_players'] as $table) {
            $this->assertCount(1, array_filter($this->db->getQueryLog(), fn ($q) => str_starts_with(explode(' from ', $q['query'], 2)[1] ?? '', '"clubora"."'.$table.'"')), $table);
        }
        $this->db->disableQueryLog();
    }

    public function test_configuration_actions_create_update_and_reload_revisions_in_the_existing_workflow(): void
    {
        $this->partialMock(BackofficeReadContext::class, fn ($mock) => $mock
            ->shouldReceive('duringRender')->andReturnUsing(fn ($next) => $next()));
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs($this->actor, 'clubunio');
        Filament::setTenant($this->tenant);
        $ui = Livewire::test(ContributionBasisActionsHarness::class)
            ->assertActionVisible('policy')->assertActionVisible('teamRate')->assertActionVisible('primaryTeam')
            ->callAction('policy', data: ['season_id' => 1, 'basis' => 'team', 'multiple_teams' => 'highest_contribution', 'active' => true])
            ->assertHasNoErrors()->assertActionNotMounted('policy');
        $this->assertSame('team', ContributionPolicy::sole()->basis);
        $this->assertSame('highest_contribution', ContributionPolicy::sole()->multiple_teams);
        $this->assertSame(1, ContributionPolicy::sole()->revision);
        $ui->mountAction('policy')->set('mountedActions.0.data.season_id', 1)
            ->assertSchemaStateSet(['revision' => 1, 'basis' => 'team', 'multiple_teams' => 'highest_contribution'], 'mountedActionSchema0')
            ->set('mountedActions.0.data.multiple_teams', 'primary_team')->callMountedAction()->assertHasNoErrors();
        $this->assertSame(2, ContributionPolicy::sole()->revision);
        $this->assertSame('primary_team', ContributionPolicy::sole()->multiple_teams);
        $ui->callAction('teamRate', data: ['season_id' => 1, 'team_season_id' => 1, 'price_id' => 1, 'active' => true])->assertHasNoErrors();
        $ui->mountAction('teamRate')->set('mountedActions.0.data.season_id', 1)->set('mountedActions.0.data.team_season_id', 1)
            ->assertSchemaStateSet(['revision' => 1, 'price_id' => 1], 'mountedActionSchema0');
        ContributionTeamRate::query()->increment('revision');
        $ui->set('mountedActions.0.data.price_id', 2)->callMountedAction()->assertActionMounted('teamRate')
            ->assertHasFormErrors(['revision', 'season_id'], 'mountedActionSchema0');
        $this->assertSame(1, ContributionTeamRate::sole()->price_id);
        $this->assertSame(2, ContributionTeamRate::sole()->revision);
        $this->assertSame(0, Invoice::count());
        Filament::setTenant(null);
    }

    public function test_primary_team_action_uses_member_assignments_and_remembers_existing_choice(): void
    {
        $this->partialMock(BackofficeReadContext::class, fn ($mock) => $mock
            ->shouldReceive('duringRender')->andReturnUsing(fn ($next) => $next()));
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs($this->actor, 'clubunio');
        Filament::setTenant($this->tenant);
        $ui = Livewire::test(ContributionBasisActionsHarness::class)
            ->callAction('primaryTeam', data: ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 1, 'active' => true])->assertHasNoErrors()
            ->mountAction('primaryTeam')->set('mountedActions.0.data.season_id', 1)->set('mountedActions.0.data.member_id', 1)
            ->assertSchemaStateSet(['revision' => 1, 'team_season_id' => 1, 'member_id' => 1], 'mountedActionSchema0');
        $ui->set('mountedActions.0.data.team_season_id', 2)->callMountedAction()->assertActionMounted('primaryTeam')
            ->assertHasFormErrors(['team_season_id'], 'mountedActionSchema0');
        $this->assertSame(1, ContributionPrimaryTeam::sole()->team_season_id);
        $this->assertSame(1, ContributionPrimaryTeam::sole()->revision);
        Filament::setTenant(null);
    }

    public function test_configuration_permissions_distinguish_create_update_and_deactivate(): void
    {
        $profile = $this->insert('access_profiles', ['permissions' => json_encode(['contributions.view', 'contributions.create'])]);
        $this->insert('account_roles', ['code' => 'profile']);
        $this->db->table('clubora.tenant_accounts')->update(['role' => 'profile', 'access_profile_id' => $profile]);
        $policy = $this->policy();
        $this->reject(fn () => $this->policy(), HttpException::class);
        $this->db->table('clubora.access_profiles')->update(['permissions' => json_encode(['contributions.view', 'contributions.update'])]);
        $this->policy('primary_team');
        $data = ['season_id' => 1, 'basis' => 'team', 'multiple_teams' => null, 'active' => false, 'revision' => 2];
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $data), HttpException::class);
        $this->db->table('clubora.access_profiles')->update(['permissions' => json_encode(['contributions.view', 'contributions.update', 'contributions.deactivate'])]);
        $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $data);
        $this->assertFalse(ContributionPolicy::sole()->active);
        $restore = array_replace($data, ['active' => true, 'revision' => 3]);
        $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $restore), HttpException::class);
        $this->db->table('clubora.access_profiles')->update(['permissions' => json_encode(['contributions.view', 'contributions.update', 'contributions.restore'])]);
        $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, $policy->id, $restore);
        $this->assertTrue(ContributionPolicy::sole()->active);
    }

    public function test_batch_pagination_uses_25_members_and_never_creates_twice(): void
    {
        $this->policy();
        $this->rate();
        for ($id = 3; $id <= 27; $id++) {
            $this->insert('members', ['id' => $id, 'first_name' => 'Synthetic '.$id]);
            $this->insert('team_players', ['member_id' => $id, 'team_season_id' => 1]);
        }
        $batches = app(ContributionBatchService::class);
        $first = $batches->preview($this->actor, $this->tenant, 1);
        $this->assertCount(25, $first['rows']);
        $second = $batches->preview($this->actor, $this->tenant, 1, $first['next']);
        $this->assertCount(1, $second['rows']);
        $this->assertNull($second['next']);
        $results = $batches->create($this->actor, $this->tenant, $first);
        $this->assertCount(25, array_filter($results, fn ($r) => isset($r['invoice_id'])));
        $batches->create($this->actor, $this->tenant, $first);
        $this->assertSame(25, Invoice::count());
    }

    public function test_primary_choice_changes_invalidate_preview_and_no_players_still_stop_team_mode(): void
    {
        $this->policy('primary_team');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $primary = $this->policies->save($this->actor, $this->tenant, ContributionPrimaryTeam::class, null,
            ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 1, 'active' => true]);
        $preview = $this->preview();
        $this->policies->save($this->actor, $this->tenant, ContributionPrimaryTeam::class, $primary->id,
            ['season_id' => 1, 'member_id' => 1, 'team_season_id' => 2, 'active' => true, 'revision' => 1]);
        $this->reject(fn () => $this->invoices->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint']));
        $this->db->table('clubora.team_players')->update(['active' => false]);
        $this->reject(fn () => $this->preview());
        $this->assertSame(0, Invoice::count());
    }

    public function test_lower_candidate_changes_also_invalidate_highest_tariff_previews(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        $preview = $this->preview();
        ContributionPrice::whereKey(1)->update(['amount' => '260.0000']);
        $updated = $this->preview();
        $this->assertSame(40000, $updated['net_cents']);
        $this->assertNotSame($preview['fingerprint'], $updated['fingerprint']);
        $this->reject(fn () => $this->invoices->create($this->actor, $this->tenant, 1, 1, $preview['fingerprint']));
        $this->assertSame(0, Invoice::count());
    }

    public function test_tariff_comparison_uses_four_decimal_places_before_rounding(): void
    {
        $this->policy('highest_contribution');
        $this->rate();
        $this->rate(2, 2);
        $this->secondTeam();
        ContributionPrice::whereKey(1)->update(['amount' => '250.0048']);
        ContributionPrice::whereKey(2)->update(['amount' => '250.0049']);
        $preview = $this->preview();
        $this->assertSame(25000, $preview['gross_cents']);
        $this->assertSame(2, $preview['contribution_basis']['team_season_id']);
        $this->assertSame(502, $preview['bexio_product_id']);
    }

    public function test_invalid_configuration_errors_and_action_labels_use_own_de_en_catalogues(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $error = $this->reject(fn () => $this->policies->save($this->actor, $this->tenant, ContributionPolicy::class, null,
                ['season_id' => 1, 'basis' => 'unsupported', 'active' => true]));
            $this->assertSame(trans('contribution_basis.invalid'), $error->errors()['basis'][0]);
            $actions = ContributionBasisActions::make();
            $this->assertSame(trans('contribution_basis.policy'), $actions[0]->getLabel());
            $this->assertSame(trans('contribution_basis.teamRate'), $actions[1]->getLabel());
            $this->assertSame(trans('contribution_basis.primaryTeam'), $actions[2]->getLabel());
            $this->assertSame(['policy', 'teamRate', 'primaryTeam'], array_map(fn ($action) => $action->getName(), $actions));
        }
    }
}

class ContributionBasisActionsHarness extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public array $calculation = [];

    public array $batch = [];

    public array $batchResults = [];

    public function policyAction(): Action
    {
        return ContributionBasisActions::make()[0];
    }

    public function teamRateAction(): Action
    {
        return ContributionBasisActions::make()[1];
    }

    public function primaryTeamAction(): Action
    {
        return ContributionBasisActions::make()[2];
    }

    public function render(): string
    {
        return '<div>{{ $this->policyAction }}{{ $this->teamRateAction }}{{ $this->primaryTeamAction }}<x-filament-actions::modals /></div>';
    }
}
