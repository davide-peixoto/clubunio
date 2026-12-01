<?php

namespace Tests\Feature;

use App\ClubUnio\Services\{ActiveTenant, ClubhouseRequestService};
use App\Livewire\ClubUnio\ClubhouseRequestsWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{Date, DB};
use Livewire\Livewire;
use Tests\Concerns\ClubhouseRequestsFixture;
use Tests\TestCase;

class ClubhouseRequestsWorkspaceTest extends TestCase
{
    use ClubhouseRequestsFixture;

    protected function setUp(): void
    {
        $path = dirname(__DIR__, 2).'/storage/framework/views/clubhouse-requests-tests-'.getmypid();
        if (! is_dir($path)) {
            mkdir($path, 0775, true);
        }
        $oldEnv = $_ENV['VIEW_COMPILED_PATH'] ?? null;
        $oldServer = $_SERVER['VIEW_COMPILED_PATH'] ?? null;
        $_ENV['VIEW_COMPILED_PATH'] = $_SERVER['VIEW_COMPILED_PATH'] = $path;
        try {
            parent::setUp();
        } finally {
            if ($oldEnv === null) {
                unset($_ENV['VIEW_COMPILED_PATH']);
            } else {
                $_ENV['VIEW_COMPILED_PATH'] = $oldEnv;
            }
            if ($oldServer === null) {
                unset($_SERVER['VIEW_COMPILED_PATH']);
            } else {
                $_SERVER['VIEW_COMPILED_PATH'] = $oldServer;
            }
        }
        $this->requestsFixture();
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant($this->club, isQuiet: true);
        auth('clubunio')->setUser($this->admin);
        $this->mock(ActiveTenant::class, function ($mock) {
            $mock->shouldReceive('key')->andReturn('requests-test');
            $mock->shouldReceive('assertSnapshot')->andReturnNull();
        });
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_blade_component_alias_resolves_without_prior_class_registration(): void
    {
        [$name, $class] = app('livewire.factory')->resolveComponentNameAndClass('clubunio.clubhouse-requests-workspace');
        $this->assertSame('clubunio.clubhouse-requests-workspace', $name);
        $this->assertSame(ClubhouseRequestsWorkspace::class, $class);
        $this->assertInstanceOf(ClubhouseRequestsWorkspace::class, Livewire::new('clubunio.clubhouse-requests-workspace'));
    }

    public function test_both_locales_render_list_calendar_detail_and_configuration_with_escaped_text(): void
    {
        $record = $this->createRequestRecord(['subject' => '<script>unsafe</script>']);
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = Livewire::test('clubunio.clubhouse-requests-workspace', ['tenantId' => 71]);
            $page->assertSee(trans('clubhouse_requests.new_request'))->assertDontSee('<script>unsafe</script>', false)
                ->call('openRequest', $record['id'])->assertSee(trans('clubhouse_requests.history'))
                ->set('date', '2026-11-26')->set('viewMode', 'week')->assertSee('2026-11-26')
                ->set('viewMode', 'month')->assertHasNoErrors()
                ->call('configure', 'settings')->assertSee(trans('clubhouse_requests.requests_public_enabled'))
                ->call('configure', 'resources')->assertSee(trans('clubhouse_requests.capacity'))
                ->call('configure', 'blocks')->assertSee(trans('clubhouse_requests.reason'));
        }
    }

    public function test_portal_member_creates_general_inquiry_without_admin_controls(): void
    {
        auth('portal')->setUser($this->reader);
        $page = Livewire::test('clubunio.clubhouse-requests-workspace', ['tenantId' => 71, 'guard' => 'portal']);
        $page->assertDontSee(trans('clubhouse_requests.settings'))
            ->set('draft.kind', 'inquiry')->set('draft.subject', 'General question')->set('draft.message', 'Synthetic')
            ->set('draft.contact_name', 'Test')->set('draft.contact_email', 'test@example.invalid')
            ->call('createRequest')->assertHasNoErrors()->assertSee(trans('clubhouse_requests.no_dates'));
        $this->assertSame(1, app(ClubhouseRequestService::class)->query($this->club)->count());
        $page->call('configure', 'settings')->assertForbidden();
    }

    public function test_revoked_actor_and_changed_context_block_writes(): void
    {
        $page = Livewire::test('clubunio.clubhouse-requests-workspace', ['tenantId' => 71]);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        $page->call('configure', 'resources')->assertForbidden();
    }

    public function test_native_forms_and_side_panels_open_and_close_without_browser_confirmation(): void
    {
        $page = Livewire::test('clubunio.clubhouse-requests-workspace', ['tenantId' => 71]);
        $page->assertSee('clubunio-clubhouse-workspace.css', false)->assertSee('cu-cr-list-surface', false)
            ->assertDontSee('wire:confirm=', false)->assertDontSee('<style>', false)
            ->call('startRequest')->assertSet('creating', true)->assertSee('fi-fo-text-input', false)
            ->assertDispatched('open-modal')->call('closeCreate')->assertSet('creating', false)
            ->call('configure', 'resources')->assertSee('fi-fo-toggle', false)
            ->call('closeConfiguration')->assertSet('adminPanel', '');
        $this->assertSame(0, app(ClubhouseRequestService::class)->query($this->club)->count());
    }

    public function test_native_transition_dialog_requires_reply_and_preserves_authorization(): void
    {
        $record = $this->createRequestRecord();
        $page = Livewire::test('clubunio.clubhouse-requests-workspace', ['tenantId' => 71]);
        $page->call('openRequest', $record['id'])
            ->callAction('transition', data: ['reply' => ''], arguments: ['operation' => 'reject'])
            ->assertHasActionErrors(['reply' => 'required']);
        $this->assertSame('submitted', app(ClubhouseRequestService::class)->show($this->admin, $this->club, $record['id'])['status']);
        $page->unmountAction()->callAction('transition', data: ['reply' => 'Synthetic rejection'], arguments: ['operation' => 'reject'])
            ->assertHasNoErrors()->assertSet('selected.status', 'rejected');

        $other = $this->createRequestRecord(['subject' => 'Other request']);
        $page->call('openRequest', $other['id']);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        $page->callAction('transition', arguments: ['operation' => 'confirm'])->assertForbidden();
    }

    public function test_translation_keys_and_placeholders_match(): void
    {
        $de = require lang_path('de/clubhouse_requests.php');
        $en = require lang_path('en/clubhouse_requests.php');
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ($de as $key => $value) {
            preg_match_all('/:[a-z_]+/', $value, $left);
            preg_match_all('/:[a-z_]+/', $en[$key], $right);
            $this->assertSame($left[0], $right[0], $key);
        }
    }

    public function test_clubhouse_hub_uses_one_navigation_and_preserves_each_management_section(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $hub = Livewire::test('clubunio.clubhouse-hub', ['tenantId' => 71]);
            $hub->assertSee(trans('clubhouse_requests.section'))->assertSee(trans('clubhouse.overview'))
                ->assertDontSee('href="http://localhost:8093/clubhouse-requests', false)
                ->call('selectTab', 'requests')->assertSeeLivewire('clubunio.clubhouse-requests-workspace')
                ->assertSee(trans('clubhouse_requests.new_request'))
                ->call('selectTab', 'hours')->assertSee(trans('clubhouse.add_opening'))
                ->call('selectTab', 'menus')->assertSee(trans('clubhouse.add_menu'))
                ->call('selectTab', 'access')->assertSee(trans('clubhouse.assign_role'))
                ->call('selectTab', 'overview')->assertHasNoErrors();
        }
        $this->assertFalse(\App\ClubUnio\Pages\ClubhouseRequests::shouldRegisterNavigation());
    }

    public function test_request_only_member_does_not_load_management_or_private_menu_drafts(): void
    {
        app(\App\ClubUnio\Services\ClubhouseMenus::class)->save($this->admin, $this->club, null, $this->menu(['title_de' => 'Private draft sentinel']));
        auth('portal')->setUser($this->reader);
        $hub = Livewire::test('clubunio.clubhouse-hub', ['tenantId' => 71, 'guard' => 'portal']);
        $hub->assertSet('tab', 'requests')->assertSeeLivewire('clubunio.clubhouse-requests-workspace')
            ->assertDontSee('Private draft sentinel')->assertDontSee(trans('clubhouse.add_menu'));
        $hub->call('selectTab', 'menus')->assertForbidden();
        Livewire::test(\App\Livewire\ClubUnio\ClubhouseWorkspace::class, ['tenantId' => 71, 'guard' => 'portal', 'initialTab' => 'menus', 'embedded' => true])->assertForbidden();
    }

    public function test_hub_rechecks_revoked_membership_and_rejects_foreign_tenants(): void
    {
        $hub = Livewire::test('clubunio.clubhouse-hub', ['tenantId' => 71]);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        $hub->call('selectTab', 'requests')->assertForbidden();
        auth('portal')->setUser($this->reader);
        Livewire::test('clubunio.clubhouse-hub', ['tenantId' => 72, 'guard' => 'portal'])->assertForbidden();
    }

    public function test_legacy_backoffice_and_portal_links_point_to_the_shared_request_tab(): void
    {
        Livewire::withQueryParams(['request' => '123'])->test(\App\ClubUnio\Pages\ClubhouseRequests::class)
            ->assertRedirect(\App\ClubUnio\Pages\Clubhouse::getUrl(['tab' => 'requests', 'request' => '123']));
        $request = \Illuminate\Http\Request::create('/portal/synthetic-club/clubhouse/requests?request=123');
        $request->setLaravelSession(app('session')->driver('array'));
        $request->setUserResolver(fn () => $this->reader);
        $response = app(\App\ClubUnio\Http\ClubhouseController::class)->portalRequests($request, $this->club);
        $this->assertSame(route('clubunio.portal.clubhouse', ['tenant' => 'synthetic-club', 'tab' => 'requests', 'request' => '123']), $response->getTargetUrl());
    }

    public function test_direct_request_link_loads_the_request_inside_the_clubhouse_hub(): void
    {
        $record = $this->createRequestRecord();
        Livewire::withQueryParams(['tab' => 'requests', 'request' => (string) $record['id']])
            ->test('clubunio.clubhouse-hub', ['tenantId' => 71])->assertSet('tab', 'requests')
            ->assertSeeLivewire('clubunio.clubhouse-requests-workspace')->assertSee(trans('clubhouse_requests.history'))
            ->assertSee($record['subject']);
        Livewire::withQueryParams(['tab' => 'hours', 'request' => (string) $record['id']])
            ->test('clubunio.clubhouse-hub', ['tenantId' => 71])->assertSet('tab', 'hours')
            ->assertSee(trans('clubhouse.add_opening'))->assertDontSee(trans('clubhouse_requests.history'));
    }
}
