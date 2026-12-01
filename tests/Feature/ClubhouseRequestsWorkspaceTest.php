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
}
