<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Pages\ContributionPreview;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\ContributionBatchService;
use App\ClubUnio\Services\ContributionDecisionService;
use App\ClubUnio\Services\ModulePermissionService;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContributionDecisionUiTest extends TestCase
{
    private ContributionDecisionUiDomain $domain;

    private ContributionDecisionUiPermissions $permissions;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenants (id integer PRIMARY KEY, slug text, name text)');
        $db->statement('CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean)');
        $db->statement('CREATE TABLE clubora.tenant_accounts (tenant_id integer, account_id integer, contribution_decision_ui_actor_id integer, role text)');
        $db->statement('CREATE TABLE clubora.members (id integer PRIMARY KEY, tenant_id integer, member_number integer, legacy_id integer, first_name text, last_name text, company text, archived_at text)');
        $db->statement('CREATE TABLE clubora.seasons (id integer PRIMARY KEY, tenant_id integer, name text, active boolean)');
        $db->table('clubora.tenants')->insert(['id' => 1, 'slug' => 'contribution-ui', 'name' => 'Synthetic club']);
        $db->table('clubora.accounts')->insert(['id' => 7, 'active' => true, 'api_only' => false]);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 7, 'contribution_decision_ui_actor_id' => 7, 'role' => 'profile']);
        $db->table('clubora.members')->insert(['id' => 12, 'tenant_id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member']);
        $db->table('clubora.seasons')->insert(['id' => 4, 'tenant_id' => 1, 'name' => '2026/27', 'active' => true]);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->tenant = (new Tenant)->forceFill(['id' => 1, 'slug' => 'contribution-ui', 'name' => 'Synthetic club']);
        $actor = (new ContributionDecisionUiActor)->forceFill(['id' => 7, 'active' => true, 'api_only' => false]);
        Filament::auth()->setUser($actor);
        Filament::setTenant($this->tenant);
        $this->domain = new ContributionDecisionUiDomain;
        $this->permissions = new ContributionDecisionUiPermissions;
        app()->instance(ContributionDecisionService::class, $this->domain);
        app()->instance(ModulePermissionService::class, $this->permissions);
        $this->partialMock(BackofficeReadContext::class, fn ($mock) => $mock
            ->shouldReceive('duringRender')->andReturnUsing(fn ($next) => $next()));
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

    private function page()
    {
        return Livewire::test(ContributionDecisionUiHarness::class);
    }

    public function test_calculate_header_action_opens_the_same_explicit_decision_dialog(): void
    {
        Livewire::test(ContributionDecisionUiActionsHarness::class)
            ->callAction('calculate', data: ['member_id' => 12, 'season_id' => 4])
            ->assertHasNoActionErrors()->assertDispatched('open-modal', id: 'contribution-decision')
            ->assertSet('decisionContext.member_id', 12)->assertSet('decisionChoice', 'create')
            ->assertSet('decisionConfirmed', false)->assertSee('225.01');
        self::assertCount(1, $this->domain->previews);
        self::assertSame([], $this->domain->applications);
    }

    public function test_single_preview_opens_modal_and_server_amounts_require_explicit_confirmation(): void
    {
        $page = $this->page()->call('openDecision', 12, 4)
            ->assertDispatched('open-modal', id: 'contribution-decision')
            ->assertSet('decisionContext.member_id', 12)->assertSet('decisionContext.season_id', 4)
            ->assertSet('decisionChoice', 'create')->assertSet('decisionConfirmed', false)
            ->assertSee('250.01')->assertSee('225.01')->assertDontSee('wire:click="createDraft"', false)
            ->call('applyDecision')->assertHasErrors(['decisionConfirmed']);
        self::assertSame([], $this->domain->applications);
        $page->set('decisionConfirmed', true)->call('applyDecision')->assertHasNoErrors()->assertRedirect();
        self::assertSame([[7, 1, 12, 4, null, 'create', str_repeat('a', 64)]], $this->domain->applications);
        $page->assertSet('decision', [])->assertSet('decisionContext', [])->assertSet('decisionConfirmed', false);
    }

    public function test_team_selection_repreviews_on_server_and_resets_confirmation_and_choice(): void
    {
        $this->domain->teamMode = true;
        $page = $this->page()->call('openDecision', 12, 4)
            ->assertSet('decision.calculation', null)->assertSet('decisionChoice', '')
            ->assertSee(trans('contribution_decisions.select_primary'))
            ->set('primaryTeamId', '21')->assertSet('decision.primary_team_id', 21)
            ->assertSet('decisionChoice', 'create')->assertSee('225.01')
            ->set('decisionConfirmed', true)->set('primaryTeamId', '22')
            ->assertSet('decisionConfirmed', false)->assertSet('decision.primary_team_id', 22)->assertSee('335.00');
        self::assertSame([[7, 1, 12, 4, null], [7, 1, 12, 4, 21], [7, 1, 12, 4, 22]], $this->domain->previews);
        self::assertSame([], $this->domain->applications);
        $page->set('decisionConfirmed', true)->call('applyDecision')->assertRedirect();
        self::assertSame(22, $this->domain->applications[0][4]);
    }

    public function test_existing_invoice_defaults_keep_and_never_silently_adjusts(): void
    {
        $this->domain->existing = true;
        $page = $this->page()->call('openDecision', 12, 4)->assertSet('decisionChoice', 'keep')
            ->assertSee('200.00')->assertSee('+7.77')->set('decisionConfirmed', true)
            ->set('decisionChoice', 'adjust')->assertSet('decisionConfirmed', false)
            ->call('applyDecision')->assertHasErrors(['decisionConfirmed']);
        self::assertSame([], $this->domain->applications);
        $page->call('refreshDecision')->assertSet('decisionChoice', 'keep')->assertSet('decisionConfirmed', false)
            ->set('decisionConfirmed', true)->call('applyDecision')->assertRedirect();
        self::assertSame('keep', $this->domain->applications[0][5]);
    }

    public function test_error_batch_rows_open_comparison_and_allow_only_keep_for_existing_invoice(): void
    {
        $this->domain->existing = $this->domain->error = true;
        app()->instance(ContributionBatchService::class, new class
        {
            public function preview($actor, $tenant, $season, $after = 0): array
            {
                return ['season_id' => $season, 'rows' => [['member_id' => 12, 'member' => 'Synthetic member',
                    'error' => trans('contribution_decisions.select_primary')]], 'next' => null];
            }
        });
        $page = $this->page()->call('loadFixtureBatch')->assertSee('openDecision(12, 4)', false)
            ->assertDontSee('wire:click="createBatch"', false)->call('openDecision', 12, 4)
            ->assertSet('decision.allowed_choices', ['keep'])->assertSet('decisionChoice', 'keep')
            ->assertSee(trans('contribution_decisions.select_primary'));
        $page->set('decisionChoice', 'adjust')->set('decisionConfirmed', true)->call('applyDecision')
            ->assertHasErrors(['decisionChoice']);
        self::assertSame([], $this->domain->applications);
    }

    public function test_old_create_draft_endpoint_still_requires_confirmation_and_batch_is_forbidden(): void
    {
        $this->page()->call('openDecision', 12, 4)->call('createDraft')->assertHasErrors(['decisionConfirmed']);
        $this->page()->call('createBatch')->assertForbidden();
        self::assertSame([], $this->domain->applications);
    }

    public function test_readonly_profile_can_preview_but_cannot_apply_any_decision(): void
    {
        $this->permissions->writes = false;
        $this->page()->call('openDecision', 12, 4)->assertSee('225.01')
            ->set('decisionConfirmed', true)->call('applyDecision')->assertForbidden();
        $this->domain->existing = true;
        $this->page()->call('openDecision', 12, 4)->assertSet('decisionChoice', 'keep')
            ->set('decisionConfirmed', true)->call('applyDecision')->assertForbidden();
        self::assertSame([], $this->domain->applications);
    }

    public function test_context_rejects_tenant_switch_without_calling_apply(): void
    {
        $page = $this->page()->call('openDecision', 12, 4)->set('decisionConfirmed', true);
        Filament::setTenant((new Tenant)->forceFill(['id' => 2, 'slug' => 'other']));
        $page->call('applyDecision')->assertForbidden();
        self::assertSame([], $this->domain->applications);
    }

    public function test_fresh_write_permissions_are_required_even_with_an_old_render_snapshot(): void
    {
        $page = new ContributionPreview;
        $page->openDecision(12, 4);
        $page->decisionConfirmed = true;
        $request = Request::create('/livewire/update', 'POST');
        $snapshot = ['account' => 7, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        $request->attributes->set(BackofficeReadContext::class, $snapshot);
        app()->instance('request', $request);
        $this->permissions->writes = false;
        try {
            $page->applyDecision();
            self::fail('Stale render rights accepted');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
        self::assertSame($snapshot, request()->attributes->get(BackofficeReadContext::class));
        self::assertSame([], $this->domain->applications);
    }

    public function test_invoice_permissions_are_required_separately_for_create_and_update(): void
    {
        $this->permissions->denied = ['invoices.create'];
        $this->page()->call('openDecision', 12, 4)->set('decisionConfirmed', true)->call('applyDecision')->assertForbidden();
        $this->domain->existing = true;
        $this->permissions->denied = ['invoices.update'];
        $this->page()->call('openDecision', 12, 4)->set('decisionConfirmed', true)->call('applyDecision')->assertForbidden();
        self::assertSame([], $this->domain->applications);
    }

    public function test_optional_team_tariffs_render_but_local_invoices_do_not_show_unknown_bexio_status(): void
    {
        $this->domain->existing = $this->domain->provider = $this->domain->teamPrices = $this->domain->teamMode = true;
        $this->domain->local = true;
        $this->page()->call('openDecision', 12, 4)->assertSee('Alpha tariff')->assertSee('123.45')
            ->assertDontSee(trans('contribution_decisions.provider_unknown'))
            ->assertDontSee(trans('contribution_decisions.adjustment_provider_unavailable'));
    }

    public function test_locked_preview_cannot_be_replaced_by_client_amounts(): void
    {
        $page = $this->page()->call('openDecision', 12, 4);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('decision.calculation.net_cents', 1);
    }

    public function test_locked_member_context_cannot_be_replaced(): void
    {
        $page = $this->page()->call('openDecision', 12, 4);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('decisionContext.member_id', 900);
    }

    public function test_unpreviewed_primary_cannot_be_silently_ignored(): void
    {
        $page = new ContributionPreview;
        $page->openDecision(12, 4);
        $page->primaryTeamId = '22';
        $page->decisionConfirmed = true;
        try {
            $page->applyDecision();
            self::fail('Unpreviewed team accepted');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('primaryTeamId', $error->errors());
        }
        self::assertFalse($page->decisionConfirmed);
        self::assertSame([], $this->domain->applications);
    }

    public function test_domain_conflict_resets_confirmation_without_redirect_or_second_attempt(): void
    {
        $this->domain->conflict = true;
        $this->page()->call('openDecision', 12, 4)->set('decisionConfirmed', true)->call('applyDecision')
            ->assertHasErrors(['contribution'])->assertSet('decisionConfirmed', false)->assertNoRedirect();
        self::assertCount(1, $this->domain->applications);
    }

    public function test_invalid_existing_amounts_remain_unavailable_not_zero_and_cannot_adjust(): void
    {
        $this->domain->existing = $this->domain->invalidExistingAmounts = true;
        $page = $this->page()->call('openDecision', 12, 4)->assertHasNoErrors()
            ->assertSet('decision.existing.id', 88)->assertSet('decision.existing.gross_cents', null)
            ->assertSet('decision.existing.discount_cents', null)->assertSet('decision.existing.net_cents', null)
            ->assertSet('decision.adjustment.editable', false)->assertSet('decision.delta_cents', null)
            ->assertSet('decision.allowed_choices', ['keep'])->assertSee(trans('contribution_decisions.invalid_existing_amounts'))
            ->assertSee(trans('contribution_decisions.workflow_unknown'))->assertDontSee('CHF 0.00');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $amounts = [];
        foreach ($dom->getElementsByTagName('section') as $section) {
            if ($section->getAttribute('aria-label') !== trans('contribution_decisions.existing')) {
                continue;
            }
            foreach ($section->getElementsByTagName('dd') as $amount) {
                $amounts[] = trim($amount->textContent);
            }
        }
        self::assertSame(array_fill(0, 3, trans('contribution_decisions.unavailable')), $amounts);
        $page->set('decisionChoice', 'adjust')->set('decisionConfirmed', true)->call('applyDecision')->assertHasErrors(['decisionChoice']);
        self::assertSame([], $this->domain->applications);
    }

    public function test_pending_operation_blocks_all_new_choices_and_explicit_reconcile_only_refreshes(): void
    {
        $this->domain->existing = $this->domain->pending = true;
        $page = $this->page()->call('openDecision', 12, 4)
            ->assertSet('decision.allowed_choices', [])->assertSet('decisionChoice', '')
            ->assertSee(trans('contribution_decisions.pending_adjustment'))
            ->assertSee(trans('contribution_decisions.pending_state_uncertain'))
            ->assertSee('wire:click="reconcileDecision"', false)
            ->assertDontSee('name="contribution-decision-choice"', false)
            ->assertDontSee('type="submit"', false)
            ->set('decisionChoice', 'keep')->set('decisionConfirmed', true)
            ->call('applyDecision')->assertHasErrors(['contribution'])->assertSet('decisionConfirmed', false);
        self::assertSame([], $this->domain->applications);
        $page->call('reconcileDecision')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('decision.pending_operation', null)->assertSet('decisionChoice', 'keep')
            ->assertSet('decisionConfirmed', false)->assertSet('decisionContext.member_id', 12);
        self::assertSame([[7, 1, 12, 4]], $this->domain->reconciliations);
        self::assertCount(2, $this->domain->previews);
        self::assertSame([], $this->domain->applications);
    }

    public function test_reconcile_requires_each_write_sync_and_send_permission(): void
    {
        $this->domain->existing = $this->domain->pending = true;
        foreach (['contributions.update', 'invoices.update', 'bexio.sync', 'invoices.send'] as $permission) {
            $this->permissions->denied = [$permission];
            $this->page()->call('openDecision', 12, 4)->assertDontSee('wire:click="reconcileDecision"', false)
                ->call('reconcileDecision')->assertForbidden();
        }
        self::assertSame([], $this->domain->reconciliations);
        self::assertSame([], $this->domain->applications);
    }

    public function test_pending_not_reconcilable_and_wrong_context_reject_direct_reconcile(): void
    {
        $this->domain->existing = $this->domain->pending = true;
        $this->domain->canReconcile = false;
        $this->page()->call('openDecision', 12, 4)->assertDontSee('wire:click="reconcileDecision"', false)
            ->call('reconcileDecision')->assertForbidden();
        $this->domain->canReconcile = true;
        $page = $this->page()->call('openDecision', 12, 4);
        Filament::setTenant((new Tenant)->forceFill(['id' => 2, 'slug' => 'other']));
        $page->call('reconcileDecision')->assertForbidden();
        self::assertSame([], $this->domain->reconciliations);
    }

    public function test_reconcile_rechecks_rights_without_stale_render_snapshot(): void
    {
        $this->domain->existing = $this->domain->pending = true;
        $page = new ContributionPreview;
        $page->openDecision(12, 4);
        $request = Request::create('/livewire/update', 'POST');
        $snapshot = ['account' => 7, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        $request->attributes->set(BackofficeReadContext::class, $snapshot);
        app()->instance('request', $request);
        $this->permissions->denied = ['bexio.sync'];
        try {
            $page->reconcileDecision();
            self::fail('Stale sync rights accepted');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
        self::assertSame($snapshot, request()->attributes->get(BackofficeReadContext::class));
        self::assertSame([], $this->domain->reconciliations);
    }

    public function test_failed_reconciliation_keeps_pending_and_never_retries_apply(): void
    {
        $this->domain->existing = $this->domain->pending = $this->domain->reconcileConflict = true;
        $this->page()->call('openDecision', 12, 4)->call('reconcileDecision')->assertHasErrors(['contribution'])
            ->assertSet('decision.pending_operation.state', 'uncertain')->assertSet('decisionConfirmed', false)->assertNoRedirect();
        self::assertCount(1, $this->domain->reconciliations);
        self::assertCount(1, $this->domain->previews);
        self::assertSame([], $this->domain->applications);
    }

    public function test_markup_escapes_labels_and_renders_optional_provider_facts_in_both_languages(): void
    {
        $this->domain->existing = true;
        $this->domain->provider = true;
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = $this->page()->call('openDecision', 12, 4)
                ->assertSee('&lt;script&gt;unsafe&lt;/script&gt;', false)->assertDontSee('<script>unsafe</script>', false)
                ->assertSee(trans('contribution_decisions.provider_unknown'))
                ->assertSee(trans('contribution_decisions.workflow_unknown'))
                ->assertSee(trans('contribution_decisions.adjustment_provider_unavailable'))
                ->assertSee('wire:submit="applyDecision"', false)->assertSee('wire:target="applyDecision"', false)
                ->assertDontSee('form="applyDecision"', false)->assertSee('flex-wrap', false)->assertSee('min-w-0', false);
            $dom = new \DOMDocument;
            @$dom->loadHTML($page->html());
            self::assertGreaterThan(0, (new \DOMXPath($dom))->query('//form[@*[name()="wire:submit"]="applyDecision"]//button[@type="submit"]')->length);
            self::assertStringNotContainsString('private-remote-hash', $page->html());
        }
    }
}

class ContributionDecisionUiHarness extends ContributionPreview
{
    public function render(): View
    {
        return view('clubunio.contribution-preview');
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function loadFixtureBatch(): void
    {
        $this->batch = app(ContributionBatchService::class)->preview(Filament::auth()->user(), Filament::getTenant(), 4);
    }
}

class ContributionDecisionUiActionsHarness extends ContributionPreview
{
    public function render(): View
    {
        return view('clubunio.contribution-preview');
    }

    protected function getHeaderActions(): array
    {
        return array_slice(parent::getHeaderActions(), 0, 2);
    }
}

class ContributionDecisionUiActor extends Account
{
    public function fresh($with = [])
    {
        return clone $this;
    }

    public function hasUnrestrictedBackofficeAccess(Model $tenant): bool
    {
        return app(BackofficeReadContext::class)->tenantsFor($this)?->contains(fn ($item) => $item->id === $tenant->id) ?? false;
    }
}

class ContributionDecisionUiPermissions
{
    public bool $writes = true;

    public array $denied = [];

    public function allows($actor, $tenant, $module, $function): bool
    {
        return ! in_array($module.'.'.$function, $this->denied, true) && ($function === 'view' || $this->writes);
    }

    public function isProfile($actor, $tenant): bool
    {
        return true;
    }
}

class ContributionDecisionUiDomain
{
    public bool $teamMode = false;

    public bool $existing = false;

    public bool $error = false;

    public bool $provider = false;

    public bool $conflict = false;

    public bool $local = false;

    public bool $teamPrices = false;

    public bool $invalidExistingAmounts = false;

    public bool $pending = false;

    public bool $canReconcile = true;

    public bool $reconcileConflict = false;

    public array $previews = [];

    public array $applications = [];

    public array $reconciliations = [];

    public function preview($actor, $tenant, $memberId, $seasonId, $primaryTeamId = null): array
    {
        $this->previews[] = [$actor->id, $tenant->id, $memberId, $seasonId, $primaryTeamId];
        $error = $this->error || ($this->teamMode && $primaryTeamId === null);

        return ['member_id' => $memberId, 'member' => 'Synthetic <script>unsafe</script>', 'season_id' => $seasonId, 'season' => '2026/27',
            'team_mode' => $this->teamMode, 'teams' => [['id' => 21, 'label' => 'Alpha']
                + ($this->teamPrices ? ['price_label' => 'Alpha tariff', 'gross_cents' => 12345] : []), ['id' => 22, 'label' => 'Beta']],
            'primary_team_id' => $primaryTeamId, 'calculation' => $error ? null : ['price' => 'Synthetic tariff', 'gross_cents' => $primaryTeamId === 22 ? 36000 : 25001,
                'discount_cents' => 2500, 'net_cents' => $primaryTeamId === 22 ? 33500 : 22501],
            'error' => $this->invalidExistingAmounts ? trans('contribution_decisions.invalid_existing_amounts') : ($error ? trans('contribution_decisions.select_primary') : null),
            'existing' => $this->existing ? ['id' => 88, 'gross_cents' => $this->invalidExistingAmounts ? null : 22000,
                'discount_cents' => $this->invalidExistingAmounts ? null : 2000, 'net_cents' => $this->invalidExistingAmounts ? null : 20000,
                'workflow' => null, 'bexio_id' => $this->local ? null : 'synthetic-remote-id'] : null,
            'adjustment' => ['editable' => ! $this->invalidExistingAmounts, 'reason' => 'contribution_decisions.'.($this->invalidExistingAmounts ? 'invalid_existing_amounts' : 'adjustment_ready'), 'source' => $this->local ? 'local' : 'bexio', 'fingerprint' => str_repeat('c', 64)]
                + ($this->provider ? ['provider_editable' => null, 'provider_reason' => 'contribution_decisions.adjustment_provider_unavailable', 'remote_status_version' => 'private-remote-hash'] : []),
            'delta_cents' => $this->existing && ! $error && ! $this->invalidExistingAmounts ? 777 : null,
            'exceptions' => ['contribution_decisions.honorary', 'contribution_decisions.free_membership', 'contribution_decisions.family_discount'],
            'fingerprint' => str_repeat($primaryTeamId === 22 ? 'b' : 'a', 64),
            'pending_operation' => $this->pending ? ['id' => 55, 'state' => 'uncertain', 'can_reconcile' => $this->canReconcile] : null,
            'allowed_choices' => $this->pending ? [] : ($this->existing ? ($error || $this->invalidExistingAmounts ? ['keep'] : ['keep', 'adjust']) : ($error ? [] : ['create']))];
    }

    public function apply($actor, $tenant, $memberId, $seasonId, $primaryTeamId, $choice, $fingerprint): Invoice
    {
        $this->applications[] = [$actor->id, $tenant->id, $memberId, $seasonId, $primaryTeamId, $choice, $fingerprint];
        if ($this->conflict) {
            throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.conflict')]);
        }

        return (new Invoice)->forceFill(['id' => 88, 'tenant_id' => $tenant->id]);
    }

    public function reconcile($actor, $tenant, $memberId, $seasonId): Invoice
    {
        $this->reconciliations[] = [$actor->id, $tenant->id, $memberId, $seasonId];
        if ($this->reconcileConflict) {
            throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.conflict')]);
        }
        $this->pending = false;

        return (new Invoice)->forceFill(['id' => 88, 'tenant_id' => $tenant->id]);
    }
}
