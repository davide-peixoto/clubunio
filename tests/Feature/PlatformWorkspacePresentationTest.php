<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class PlatformWorkspacePresentationTest extends TestCase
{
    private Tenant $tenant;
    private Account $actor;

    protected function setUp(): void
    {
        parent::setUp();
        // A presentation test must never connect to an existing project database.
        config([
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-storage.profiles_enabled' => false,
            'clubunio-tenant-ai.enabled' => false,
            'clubunio-support.enabled' => false,
        ]);
        DB::purge('clubunio');
        $this->tenant = (new Tenant)->forceFill(['id' => 999, 'slug' => 'demo', 'name' => 'Demo Club',
            'facility_planning_mode' => 'neutral', 'platform_revision' => 7, 'license_plan' => 'club', 'tenant_accounts_count' => 2]);
        $this->actor = (new Account)->forceFill(['id' => 500, 'display_name' => 'Synthetic Owner', 'active' => true, 'api_only' => false]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function context(array $query = [], array $errors = [], array $old = []): ViewErrorBag
    {
        $session = app('session')->driver();
        $session->flush();
        $session->put('_old_input', $old);
        $request = Request::create('http://localhost/platform/tenants/999'.($query ? '?'.http_build_query($query) : ''), 'GET');
        $request->setLaravelSession($session);
        app()->instance('request', $request);
        app('url')->setRequest($request);
        return (new ViewErrorBag)->put('default', new MessageBag($errors));
    }

    private function parse(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $prior = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="UTF-8">'.$html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($prior); }
        return new \DOMXPath($document);
    }

    private function show(array $query = [], array $errors = [], array $old = []): array
    {
        $bag = $this->context($query, $errors, $old);
        $html = view('clubunio.platform.show', [
            'tenant' => $this->tenant, 'actor' => $this->actor, 'errors' => $bag,
            'brand' => ['color' => '#164B8A', 'ink' => '#ffffff', 'logo' => '/brand/blue-v1/clubunio-symbol.svg', 'title' => 'Demo Club'],
            'domains' => collect(), 'accounts' => collect(), 'roles' => collect(), 'profiles' => collect(),
            'changes' => collect(), 'migrationRows' => collect(), 'syncOperations' => collect(),
            'metrics' => ['members' => 42, 'errors_7' => 3],
            'storageProfile' => null, 'storageDestinations' => collect(),
        ])->render();
        return [$this->parse($html), $html];
    }

    public function test_club_initially_exposes_only_monitoring_in_both_languages(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            [$xpath, $html] = $this->show();
            $this->assertSame(1, $xpath->query('//*[@data-platform-panel and not(@hidden)]')->length);
            $this->assertSame('monitoring', $xpath->query('//*[@data-platform-panel and not(@hidden)]')->item(0)->getAttribute('data-platform-panel'));
            $this->assertSame(1, $xpath->query('//a[@data-platform-section="monitoring" and @aria-current="page"]')->length);
            $this->assertStringContainsString(trans('platform_redesign.club_intro'), $html);
            $this->assertStringNotContainsString('platform_redesign.', $html);
        }
    }

    public function test_accounts_query_selects_the_real_accounts_panel(): void
    {
        [$xpath] = $this->show(['section' => 'accounts']);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel and not(@hidden)]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel="accounts" and not(@hidden)]//*[@id="accounts"]')->length);
        $this->assertSame(1, $xpath->query('//a[@data-platform-section="accounts" and @aria-current="page"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel="monitoring" and @hidden]')->length);
    }

    public function test_enabled_integrations_have_a_club_scoped_navigation_entry_and_quick_action_in_both_languages(): void
    {
        config(['clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true]);
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            [$xpath, $html] = $this->show(['section' => 'general']);
            $url = route('clubunio.platform.integrations', 999);
            $this->assertSame(1, $xpath->query('//nav[contains(@class,"platform-tabs")]/a[@data-platform-integrations and @href="'.$url.'"]')->length);
            $this->assertSame(trans('integrations.title'), $xpath->query('//a[@data-platform-integrations]')->item(0)->textContent);
            $this->assertSame(1, $xpath->query('//*[@data-platform-panel="monitoring"]//a[contains(@class,"cu-platform-action-card") and @href="'.$url.'"]')->length);
            $this->assertSame(1, $xpath->query('//a[@data-platform-section="general" and @aria-current="page"]')->length);
            $page = app(\App\ClubUnio\Services\PlatformReactPresentation::class)->page($html, app('request'));
            $this->assertStringContainsString('data-platform-integrations', json_encode($page, JSON_THROW_ON_ERROR));
        }
    }

    public function test_disabled_integrations_do_not_offer_an_unavailable_navigation_target(): void
    {
        config(['clubunio-integration-platform.enabled' => false]);
        [$xpath] = $this->show();
        $url = route('clubunio.platform.integrations', 999);
        $this->assertSame(0, $xpath->query('//a[@href="'.$url.'"]')->length);
    }

    public function test_invalid_section_is_not_reflected_and_falls_back_to_monitoring(): void
    {
        [$xpath, $html] = $this->show(['section' => '"><script>alert(1)</script>']);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel="monitoring" and not(@hidden)]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel and not(@hidden)]')->length);
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    public function test_domain_validation_reveals_infrastructure_and_the_domain_form(): void
    {
        [$xpath] = $this->show(['section' => 'accounts'], ['host' => ['Synthetic invalid domain']], ['operation' => 'domain', 'host' => 'invalid']);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel="infrastructure" and not(@hidden)]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-platform-panel and not(@hidden)]')->length);
        $this->assertGreaterThanOrEqual(1, $xpath->query('//*[@data-platform-panel="infrastructure"]//details[@open]//input[@name="operation" and @value="domain"]')->length);
    }

    public function test_quick_actions_and_workspace_links_target_the_current_club(): void
    {
        [$xpath] = $this->show();
        foreach (['clubunio.platform.onboarding', 'clubunio.platform.subscription', 'clubunio.platform.smtp'] as $route) {
            $url = route($route, 999);
            $this->assertSame(1, $xpath->query('//a[@href="'.$url.'"]')->length, $route);
        }
        foreach (['monitoring', 'general', 'infrastructure', 'accounts', 'history'] as $section) {
            $url = route('clubunio.platform.show', ['id' => 999, 'section' => $section]).'#'.$section;
            $this->assertSame(1, $xpath->query('//a[@data-platform-section="'.$section.'" and @href="'.$url.'"]')->length);
        }
    }

    public function test_index_renders_club_cards_and_keeps_create_dialog_closed(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $bag = $this->context();
            $rows = new Paginator(collect([$this->tenant]), 30, 1, ['path' => route('clubunio.platform.index')]);
            $html = view('clubunio.platform.index', ['rows' => $rows, 'q' => 'Demo', 'actor' => $this->actor,
                'metrics' => [999 => ['members' => 42, 'errors_7' => 3, 'last_success' => null]], 'errors' => $bag])->render();
            $xpath = $this->parse($html);
            $this->assertSame(1, $xpath->query('//article[contains(@class,"cu-platform-club-card")]')->length);
            $this->assertSame(1, $xpath->query('//dialog[@id="new-club" and not(@open) and not(@data-platform-dialog-auto-open)]')->length);
            $this->assertSame(1, $xpath->query('//input[@name="q" and @value="Demo"]')->length);
            $this->assertSame(2, $xpath->query('//article[contains(@class,"cu-platform-club-card")]//a[@href="'.route('clubunio.platform.show', 999).'"]')->length);
            $this->assertSame(1, $xpath->query('//dialog[@id="new-club"]//form[@method="post" and @action="'.route('clubunio.platform.create').'"]/input[@name="_token"]')->length);
            $this->assertSame(1, $xpath->query('//dialog[@id="new-personal-account"]//form[@action="'.route('clubunio.platform.account.create').'"]')->length);
            $this->assertSame(0, $xpath->query('//dialog[@id="new-personal-account"]//form[@action="'.route('clubunio.platform.users.create').'"]')->length);
            $this->assertStringNotContainsString('platform_redesign.', $html);
        }
    }

    public function test_personal_account_errors_reopen_only_the_personal_account_dialog_without_echoing_passwords(): void
    {
        $bag=$this->context([], ['display_name'=>['Synthetic invalid name']],
            ['username'=>'demo@example.test','display_name'=>'Demo','password'=>'never-render-this-password']);
        $html=view('clubunio.platform.index', ['rows'=>new Paginator([],30),'q'=>'','actor'=>$this->actor,'metrics'=>[],'errors'=>$bag])->render();
        $xpath=$this->parse($html);
        $this->assertSame(1,$xpath->query('//dialog[@id="new-personal-account"][@data-platform-dialog-auto-open]')->length);
        $this->assertSame(0,$xpath->query('//dialog[@id="new-club"][@data-platform-dialog-auto-open]')->length);
        $this->assertStringNotContainsString('never-render-this-password',$html);
    }
}
