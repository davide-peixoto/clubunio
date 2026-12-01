<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ActiveTenant, BackofficeReadContext, MaterialInventoryService, ModulePermissionService, TenantDomainService};
use App\Livewire\ClubUnio\MaterialInventoryWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MaterialInventoryWorkspaceTest extends TestCase
{
    private array $dto;
    private $inventory;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $compiled = storage_path('framework/views/material-inventory-tests-'.getmypid());
        if (! is_dir($compiled)) mkdir($compiled, 0775, true);
        config(['view.compiled' => $compiled, 'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY, name TEXT, slug TEXT, default_locale TEXT)');
        $db->statement('CREATE TABLE clubora.accounts(id INTEGER PRIMARY KEY, username TEXT, display_name TEXT, active INTEGER, api_only INTEGER)');
        $db->table('clubora.tenants')->insert(['id' => 71, 'name' => 'Synthetic', 'slug' => 'synthetic', 'default_locale' => 'de']);
        $db->table('clubora.accounts')->insert(['id' => 1, 'username' => 'test@example.invalid', 'display_name' => 'Synthetic', 'active' => 1, 'api_only' => 0]);
        $this->tenant = Tenant::findOrFail(71);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant($this->tenant, isQuiet: true);
        auth('clubunio')->setUser(Account::findOrFail(1));
        $reads = $this->mock(BackofficeReadContext::class);
        $reads->shouldReceive('duringRender')->andReturnUsing(fn ($callback) => $callback());
        $reads->shouldReceive('withoutSnapshot')->andReturnUsing(function ($callback) {
            if (! request()->hasSession()) request()->setLaravelSession(app('session')->driver());
            return $callback();
        });
        $this->mock(ActiveTenant::class, function ($mock) {
            $mock->shouldReceive('key')->andReturn('inventory-context');
            $mock->shouldReceive('assertSnapshot')->andReturnNull();
            $mock->shouldReceive('resolve')->andReturn($this->tenant);
        });
        $this->mock(TenantDomainService::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturnNull());
        $permissions = \Mockery::mock(new ModulePermissionService);
        $permissions->shouldReceive('canEnter')->andReturnTrue();
        $this->app->instance(ModulePermissionService::class, $permissions);
        $this->dto = [
            'capabilities' => array_fill_keys(['chief', 'view', 'manage', 'transfer', 'inventory', 'dispose', 'season_close'], true),
            'articles' => [['id' => 10, 'revision' => 2, 'name' => '<script>Kit</script>', 'kind_code' => 'jersey', 'group_code' => 'clothing', 'size' => 'M', 'number' => '7', 'unit' => 'piece', 'tracking' => 'quantity', 'dress_set_id' => 30, 'print_overrides' => [], 'active' => true]],
            'dress_sets' => [['id' => 30, 'revision' => 1, 'name' => 'Home red', 'team_season_id' => 40, 'variant_code' => 'home', 'color' => 'Red', 'manufacturer' => 'Synthetic', 'edition' => '2026', 'prints' => ['front' => ['sponsor' => 'Synthetic sponsor']], 'active' => true]],
            'locations' => [
                ['id' => 20, 'revision' => 1, 'name' => 'Warehouse', 'kind' => 'warehouse', 'team_season_id' => null, 'member_id' => null, 'accountable_member_id' => null, 'active' => true],
                ['id' => 21, 'revision' => 1, 'name' => 'Team U14', 'kind' => 'team', 'team_season_id' => 40, 'member_id' => null, 'accountable_member_id' => 50, 'active' => true],
            ],
            'balances' => [['id' => 60, 'article_id' => 10, 'location_id' => 21, 'condition_code' => 'good', 'quantity' => 12, 'revision' => 3]],
            'movements' => [], 'legacy_review' => [],
            'lookups' => ['kinds' => [['code' => 'jersey', 'name' => 'Jersey', 'active' => true]], 'groups' => [['code' => 'clothing', 'name' => 'Clothing', 'active' => true]],
                'conditions' => [['code' => 'good', 'name' => 'Good', 'active' => true]], 'dress_variants' => [['code' => 'home', 'name' => 'Home', 'active' => true]]],
            'teams' => [['id' => 40, 'name' => 'U14 2026/2027', 'season_id' => 70]], 'members' => [['id' => 50, 'name' => 'Synthetic player']],
            'pagination' => ['page' => 1, 'has_more' => false],
        ];
        $lookupId = 100;
        foreach ($this->dto['lookups'] as $kind => &$values) {
            foreach ($values as &$value) {
                $value += ['id' => $lookupId++, 'revision' => 1, 'kind' => $kind, 'name_de' => $value['name'], 'name_en' => $value['name']];
            }
            unset($value);
        }
        unset($values);
        $this->inventory = \Mockery::mock(MaterialInventoryService::class);
        $this->inventory->shouldReceive('workspace')->andReturnUsing(fn () => $this->dto);
        $this->app->instance(MaterialInventoryService::class, $this->inventory);
    }

    public function test_native_table_and_all_authorized_tabs_render_in_both_languages(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
            $page->assertSee(trans('material_inventory_ui.stock'))->assertSee('fi-ta', false)
                ->assertSee('body:has(.cu-material-inventory .fi-modal-open) .cu-help-launcher', false)
                ->assertSee('Team U14')->assertDontSee('<script>Kit</script>', false);
            foreach (['custody', 'dress_sets', 'articles', 'locations', 'movements', 'closing', 'legacy_review'] as $tab) {
                $page->call('selectTab', $tab)->assertHasNoErrors();
            }
        }
    }

    public function test_article_and_dress_forms_use_structured_native_fields(): void
    {
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $page->call('selectTab', 'articles')->assertTableActionExists('create')->mountTableAction('create')
            ->assertFormFieldExists('print_overrides.front.sponsor')->assertFormFieldExists('print_overrides.back.text')->unmountAction()
            ->call('selectTab', 'dress_sets')->mountTableAction('create')->assertFormFieldExists('prints.front.sponsor')
            ->assertFormFieldExists('prints.shorts.edition');
    }

    public function test_receive_and_stocktake_dispatch_service_commands_with_snapshot_revision(): void
    {
        $this->inventory->shouldReceive('receive')->once()->withArgs(fn ($actor, $tenant, $data) => $actor->id === 1 && $tenant->id === 71
            && $data['article_id'] == 10 && $data['to_location_id'] == 20 && $data['quantity'] == 2 && $data['revision'] === 0 && \Illuminate\Support\Str::isUuid($data['command_key']))->andReturn(['id' => 90]);
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $page->callTableAction('receive', data: ['article_id' => 10, 'to_location_id' => 20, 'quantity' => 2, 'condition_code' => 'good'])
            ->assertHasNoErrors();
        $this->inventory->shouldReceive('stocktake')->once()->withArgs(fn ($actor, $tenant, $data) => $data['balance_revision'] === 3 && $data['counted_quantity'] == 11)->andReturn(['id' => 91]);
        $page->callTableAction('stocktake', '60', data: ['article_id' => 10, 'location_id' => 21, 'condition_code' => 'good', 'counted_quantity' => 11, 'reason' => 'Synthetic count'])
            ->assertHasNoErrors();
    }

    public function test_read_only_actor_cannot_open_management_tabs_or_actions(): void
    {
        $this->dto['capabilities'] = array_fill_keys(array_keys($this->dto['capabilities']), false);
        $this->dto['capabilities']['view'] = true;
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $page->assertDontSee(trans('material_inventory_ui.receive'))->assertDontSee(trans('material_inventory_ui.close_season'))
            ->call('selectTab', 'articles')->assertForbidden();
    }

    public function test_transfer_return_disposal_and_season_closing_are_reachable_service_actions(): void
    {
        $this->inventory->shouldReceive('transfer')->once()->withArgs(fn ($a, $t, $d) => $d['from_location_id'] == 21 && $d['to_location_id'] == 20 && $d['quantity'] == 1)->andReturn(['id' => 91]);
        $this->inventory->shouldReceive('returnMaterial')->once()->withArgs(fn ($a, $t, $d) => $d['from_location_id'] == 21 && $d['to_location_id'] == 20)->andReturn(['id' => 92]);
        $this->inventory->shouldReceive('dispose')->once()->withArgs(fn ($a, $t, $d) => $d['disposition'] === 'lost' && $d['reason'] === 'Synthetic loss')->andReturn(['id' => 93]);
        $this->inventory->shouldReceive('closeSeason')->once()->withArgs(fn ($a, $t, $d) => $d['season_id'] == 70 && count($d['transfers']) === 1)->andReturn(['id' => 94]);
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $base = ['article_id' => 10, 'from_location_id' => 21, 'to_location_id' => 20, 'condition_code' => 'good', 'quantity' => 1];
        $page->callTableAction('transfer', '60', data: $base)->assertHasNoErrors()
            ->callTableAction('return', '60', data: $base)->assertHasNoErrors()
            ->callTableAction('dispose', '60', data: $base + ['disposition' => 'lost', 'reason' => 'Synthetic loss'])->assertHasNoErrors()
            ->call('selectTab', 'closing')->callTableAction('closeSeason', data: ['season_id' => 70, 'target_season_id' => null,
                'transfers' => [['from_location_id' => 21, 'to_location_id' => 20]], 'reason' => 'Synthetic close'])->assertHasNoErrors();
    }

    public function test_catalogue_edit_preserves_revision_and_structured_prints(): void
    {
        $this->inventory->shouldReceive('saveDressSet')->once()->withArgs(fn ($a, $t, $id, $d) => $id === 30 && $d['revision'] === 1
            && $d['prints']['front']['sponsor'] === 'New sponsor' && ! isset($d['prints']['back']))->andReturn(['id' => 30]);
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'dress_sets')
            ->callTableAction('edit', '30', data: ['name' => 'Home red', 'variant_code' => 'home', 'prints' => ['front' => ['sponsor' => 'New sponsor']]])->assertHasNoErrors();
    }

    public function test_native_search_and_team_filters_do_not_reset_each_other(): void
    {
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->filterTable('team_season_id', 40)
            ->searchTable('Kit')->assertCountTableRecords(1)->assertSet('tableFilters.team_season_id.value', 40)
            ->searchTable('Unmatched')->assertCountTableRecords(0)->assertSet('tableFilters.team_season_id.value', 40);
    }

    public function test_context_properties_are_locked_against_cross_tenant_switches(): void
    {
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $page->set('tenantId', 72);
    }

    public function test_receipt_confirmation_is_explicit_and_uses_its_own_revision(): void
    {
        $receipt = ['id' => 90, 'revision' => 4, 'state' => 'issued', 'can_confirm' => true, 'snapshot' => ['confirmation' => 'Synthetic acceptance']];
        $this->inventory->shouldReceive('receipt')->withAnyArgs()->andReturn($receipt);
        $this->inventory->shouldReceive('confirmReceipt')->once()->withArgs(fn ($a, $t, $id, $data) => $id === 90 && $data['revision'] === 4 && $data['accepted'])
            ->andReturn($receipt + ['confirmed_at' => now()->toIso8601String()]);
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('openReceipt', 90)
            ->assertSet('selectedReceipt.id', 90)->callAction('confirmReceipt', data: ['accepted' => false])->assertHasActionErrors(['accepted'])
            ->unmountAction()->callAction('confirmReceipt', data: ['accepted' => true])->assertHasNoErrors();
    }

    public function test_historical_reconciliation_uses_verified_count_and_preserves_review_revision(): void
    {
        $this->dto['legacy_review'] = [['id' => 80, 'revision' => 2, 'source_type' => 'receipt', 'source_id' => 90, 'state' => 'pending', 'details' => ['snapshot' => ['member' => 'Historical member']]]];
        $reconciliation = \Mockery::mock(new \App\ClubUnio\Services\MaterialInventoryReconciliationService);
        $reconciliation->shouldReceive('stage')->once()->andReturn([]);
        $reconciliation->shouldReceive('reconcile')->once()->withArgs(fn ($a, $t, $id, $data) => $id === 80 && $data['revision'] === 2
            && $data['balance_revision'] === 3 && $data['counted_quantity'] == 12 && strlen($data['evidence']) >= 10)->andReturn(['id' => 95]);
        $this->app->instance(\App\ClubUnio\Services\MaterialInventoryReconciliationService::class, $reconciliation);
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'legacy_review')
            ->callTableAction('stageHistory')->assertHasNoErrors()->callTableAction('reconcile', '80', data: [
                'article_id' => 10, 'location_id' => 21, 'condition_code' => 'good', 'counted_quantity' => 12,
                'evidence' => 'Physically counted synthetic inventory',
            ])->assertHasNoErrors();
    }

    public function test_lookup_crud_preserves_draft_and_uuid_after_conflict_and_edits_with_revision(): void
    {
        $keys = [];
        $this->inventory->shouldReceive('saveLookup')->twice()->withArgs(fn ($a, $t, $id, $data) => $id === null && $data['code'] === 'raincoat')
            ->andReturnUsing(function ($a, $t, $id, $data) use (&$keys) {
                $keys[] = $data['command_key'];
                if (count($keys) === 1) throw new \Symfony\Component\HttpKernel\Exception\HttpException(409);
                return ['id' => 105];
            });
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'lookups')
            ->assertCountTableRecords(4)->mountTableAction('createLookup')->setTableActionData([
                'kind' => 'kinds', 'code' => 'raincoat', 'name_de' => 'Regenjacke', 'name_en' => 'Raincoat', 'active' => true,
            ]);
        $uuid = $page->get('mountedActions.0.data.command_key');
        $page->callMountedTableAction()->assertHasActionErrors(['command_key'])->assertSet('mountedActions.0.data.command_key', $uuid)
            ->assertSet('mountedActions.0.data.name_de', 'Regenjacke')->assertSet('mountedActions.0.data.name_en', 'Raincoat')
            ->callMountedTableAction()->assertHasNoErrors();
        $this->assertSame([$uuid, $uuid], $keys);

        $this->inventory->shouldReceive('saveLookup')->once()->withArgs(fn ($a, $t, $id, $data) => $id === 100 && $data['revision'] === 1
            && $data['kind'] === 'kinds' && $data['code'] === 'jersey' && ! $data['active'])->andReturn(['id' => 100]);
        $page->callTableAction('editLookup', '100', data: ['name_de' => 'Trikot', 'name_en' => 'Jersey', 'active' => false])->assertHasNoErrors();
    }

    public function test_dress_set_transfer_prefills_all_sizes_and_preserves_draft_uuid_after_failure(): void
    {
        $this->dto['articles'][] = array_replace($this->dto['articles'][0], ['id' => 11, 'name' => 'Jersey L', 'size' => 'L', 'number' => '8']);
        $this->dto['balances'][] = ['id' => 61, 'article_id' => 11, 'location_id' => 21, 'condition_code' => 'good', 'quantity' => 2, 'revision' => 1];
        $keys = [];
        $this->inventory->shouldReceive('transferDressSet')->twice()->andReturnUsing(function ($a, $t, $data) use (&$keys) {
            $keys[] = $data['command_key'];
            $this->assertSame(30, $data['dress_set_id']);
            $this->assertSame([10, 11], array_column($data['lines'], 'article_id'));
            $this->assertSame([12, 2], array_column($data['lines'], 'quantity'));
            $this->assertSame(0, $data['revision']);
            $this->assertArrayNotHasKey('to_condition_code', $data['lines'][0]);
            if (count($keys) === 1) throw new \Symfony\Component\HttpKernel\Exception\HttpException(409);
            return ['id' => 90, 'operation' => 'dress_transfer', 'receipt_id' => 95];
        });
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'dress_sets')
            ->mountTableAction('transferDressSet', '30')->setTableActionData(['to_location_id' => 20, 'note' => 'Synthetic full kit']);
        $uuid = $page->get('mountedActions.0.data.command_key');
        $lines = $page->get('mountedActions.0.data.lines');
        $this->assertCount(2, $lines);
        $page->callMountedTableAction()->assertHasActionErrors(['command_key'])->assertSet('mountedActions.0.data.command_key', $uuid)
            ->assertSet('mountedActions.0.data.lines', $lines)->assertSet('mountedActions.0.data.note', 'Synthetic full kit')
            ->callMountedTableAction()->assertHasNoErrors();
        $this->assertSame([$uuid, $uuid], $keys);
    }

    public function test_inactive_lookup_filter_and_read_only_lookup_authorization(): void
    {
        $this->dto['lookups']['kinds'][0]['active'] = false;
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'lookups')
            ->filterTable('active', '0')->assertCountTableRecords(1);
        $this->dto['capabilities']['manage'] = false;
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->assertDontSee(trans('material_inventory_ui.lookups'))
            ->call('selectTab', 'lookups')->assertForbidden();
    }

    public function test_historical_receipt_namespaces_do_not_confuse_equal_ids(): void
    {
        $this->dto['historical_receipts'] = [
            ['id' => 90, 'source' => 'receipt', 'title' => 'Regular historical receipt', 'member_id' => 50, 'state' => 'confirmed', 'revision' => 4, 'pdf_available' => true],
            ['id' => 90, 'source' => 'legacy', 'title' => 'Imported historical PDF', 'member_id' => 50, 'state' => 'Historisch', 'revision' => null, 'pdf_available' => true],
        ];
        $this->inventory->shouldReceive('receipt')->withArgs(fn ($a, $t, $id) => $id === 90)->andReturn([
            'id' => 90, 'revision' => 4, 'state' => 'confirmed', 'snapshot' => ['member' => 'Synthetic player'], 'can_confirm' => false,
        ]);
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'historical_receipts')
            ->assertCountTableRecords(2)->assertCanSeeTableRecords(['receipt:90', 'legacy:90'])
            ->assertTableActionHasUrl('historyPdf', route('clubunio.material-inventory.history', ['source' => 'receipt', 'receipt' => 90]), 'receipt:90')
            ->assertTableActionHasUrl('historyPdf', route('clubunio.material-inventory.history', ['source' => 'legacy', 'receipt' => 90]), 'legacy:90')
            ->assertTableActionHasUrl('historyOriginal', route('clubunio.material-inventory.history', ['source' => 'legacy', 'receipt' => 90, 'original' => 1]), 'legacy:90')
            ->assertTableActionHidden('historyOriginal', 'receipt:90')
            ->assertTableActionHidden('viewReceipt', 'legacy:90')->callTableAction('viewReceipt', 'receipt:90')
            ->assertSet('selectedReceipt.id', 90)->assertSee(trans('material_inventory_ui.confirmed'));
    }

    public function test_bundle_validation_errors_map_back_to_lines_without_losing_command_or_inputs(): void
    {
        $this->inventory->shouldReceive('transferDressSet')->once()->andThrow(\Illuminate\Validation\ValidationException::withMessages([
            'items.0.quantity' => 'Synthetic stock conflict',
        ]));
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'dress_sets')
            ->mountTableAction('transferDressSet', '30')->setTableActionData(['to_location_id' => 20, 'note' => 'Keep this draft']);
        $uuid = $page->get('mountedActions.0.data.command_key');
        $lines = $page->get('mountedActions.0.data.lines');
        $page->callMountedTableAction()->assertHasActionErrors(['lines.0.quantity'])
            ->assertSet('mountedActions.0.data.command_key', $uuid)->assertSet('mountedActions.0.data.lines', $lines)
            ->assertSet('mountedActions.0.data.note', 'Keep this draft');
    }

    public function test_historical_review_details_link_only_matching_authorized_receipt_sources(): void
    {
        $this->dto['historical_receipts'] = [
            ['id' => 90, 'source' => 'receipt', 'title' => 'Regular evidence', 'member_id' => 50, 'state' => 'confirmed', 'revision' => 4, 'pdf_available' => true],
            ['id' => 90, 'source' => 'legacy', 'title' => 'Imported evidence', 'member_id' => 50, 'state' => 'Historisch', 'revision' => null, 'pdf_available' => true],
        ];
        $this->dto['legacy_review'] = [['id' => 80, 'revision' => 1, 'source_type' => 'legacy_receipt', 'source_id' => 90, 'state' => 'pending', 'details' => ['title' => 'Imported evidence']]];
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->call('selectTab', 'legacy_review')->mountTableAction('details', '80');
        $html = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('/historical-receipts/legacy/90/pdf', $html);
        $this->assertStringContainsString('original=1', $html);
        $this->assertStringNotContainsString('/historical-receipts/receipt/90/pdf', $html);
    }

    public function test_missing_followup_contract_does_not_expose_placeholder_actions(): void
    {
        $oldContract = \Mockery::mock();
        $oldContract->shouldReceive('workspace')->andReturnUsing(fn () => $this->dto);
        $this->app->instance(MaterialInventoryService::class, $oldContract);
        Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71])->assertDontSee(trans('material_inventory_ui.lookups'))
            ->call('selectTab', 'dress_sets')->assertTableActionHidden('transferDressSet', '30');
    }

    public function test_material_navigation_is_in_sport_only_for_the_authorized_tenant_in_both_languages(): void
    {
        $page = \App\ClubUnio\Pages\MaterialInventory::class;
        $granted = true;
        $this->mock(\App\ClubUnio\Services\MaterialInventoryAccess::class)->shouldReceive('canEnter')
            ->andReturnUsing(fn ($actor, $tenant) => $granted && (int) $actor->id === 1 && (int) $tenant->id === 71);
        app(BackofficeReadContext::class)->shouldReceive('tenantsFor')->andReturn(collect());
        app(ModulePermissionService::class)->shouldReceive('allows')->withAnyArgs()->andReturnFalse();
        $panel = \Mockery::mock(\Filament\Panel::class)->makePartial();
        $panel->shouldReceive('getResources')->andReturn([]);
        $panel->shouldReceive('getPages')->andReturn([$page]);

        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertTrue($page::canAccess());
            $item = \Filament\Navigation\NavigationItem::make($page::getNavigationLabel())->url($page::getNavigationUrl())->isActiveWhen(fn () => true);
            $parts = \App\ClubUnio\NavigationStructure::partition($panel, [\Filament\Navigation\NavigationGroup::make()->items([$item])]);
            $this->assertCount(1, $parts['navigation']);
            $this->assertSame(__('Sport'), $parts['navigation'][0]->getLabel());
            $this->assertCount(1, $parts['navigation'][0]->getItems());
            $this->assertSame($page::getNavigationUrl(), $parts['navigation'][0]->getItems()[0]->getUrl());
            $this->assertFalse($parts['navigation'][0]->isCollapsed());
            $this->assertSame([], $parts['settings']);
        }

        Filament::setTenant((new Tenant)->forceFill(['id' => 72, 'name' => 'Other', 'slug' => 'other']), isQuiet: true);
        $this->assertFalse($page::canAccess());
        $parts = \App\ClubUnio\NavigationStructure::partition($panel, []);
        $this->assertSame([], $parts['navigation']);
        $this->assertSame([], $parts['settings']);

        $primary = (new \ReflectionClass(\App\ClubUnio\NavigationStructure::class))->getConstant('PRIMARY');
        $this->assertSame(array_search('TeamMaterialResource', $primary['Sport'], true) - 1, array_search('MaterialInventory', $primary['Sport'], true));
    }

    public function test_inactive_account_and_changed_tenant_snapshot_block_livewire_requests(): void
    {
        $page = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        $page->call('selectTab', 'custody')->assertForbidden();
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => true]);
        $freshPage = Livewire::test(MaterialInventoryWorkspace::class, ['tenantId' => 71]);
        $this->mock(ActiveTenant::class, function ($mock) {
            $mock->shouldReceive('assertSnapshot')->andThrow(new \Symfony\Component\HttpKernel\Exception\HttpException(419));
        });
        $freshPage->call('selectTab', 'custody')->assertStatus(419);
    }

    public function test_translations_and_placeholders_match(): void
    {
        $de = require lang_path('de/material_inventory_ui.php');
        $en = require lang_path('en/material_inventory_ui.php');
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ($de as $key => $value) {
            preg_match_all('/:[a-z_]+/', $value, $left);
            preg_match_all('/:[a-z_]+/', $en[$key], $right);
            $this->assertSame($left[0], $right[0], $key);
        }
    }
}
