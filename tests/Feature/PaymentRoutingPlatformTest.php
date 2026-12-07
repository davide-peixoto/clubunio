<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\PlatformReactPresentation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

final class PaymentRoutingPlatformTest extends TestCase
{
    private array $connections = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-support.enabled' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club administrator');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'Synthetic'),(20,'Other');
SQL);
        foreach (['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts'] as $migration) {
            (require database_path('clubunio/'.$migration.'.php'))->up();
        }
        $routingMigrations = glob(database_path('clubunio/*payment_routing*.php'));
        $this->assertCount(1, $routingMigrations);
        (require $routingMigrations[0])->up();
        Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
        foreach (['stripe', 'payrexx', 'bexio'] as $provider) {
            $this->connections[$provider] = app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, [
                'provider' => $provider, 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0,
                'reason' => 'Synthetic routing connection setup',
            ]);
        }
        $this->connections['foreign'] = app(IntegrationConnections::class)->save(Account::findOrFail(1), 20, [
            'provider' => 'sumup', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0,
            'reason' => 'Synthetic foreign connection setup',
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function input(array $extra = []): array
    {
        return $extra + ['purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => $this->connections['stripe']->id, 'revision' => 0,
            'reason' => 'Synthetic payment policy configuration'];
    }

    private function endpoint(): string
    {
        return '/platform/tenants/10/integrations/payment-routing';
    }

    private function document(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $errors = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }

        return new \DOMXPath($document);
    }

    private function nodes(array $tree): array
    {
        $nodes = [];
        foreach ($tree as $node) {
            if (! is_array($node)) continue;
            $nodes[] = $node;
            $nodes = [...$nodes, ...$this->nodes($node['children'] ?? [])];
        }

        return $nodes;
    }

    private function diagnostics(): int
    {
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        foreach (['raisenow', 'saferpay'] as $provider) {
            $this->connections[$provider] = app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, [
                'provider' => $provider, 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0,
                'reason' => 'Synthetic diagnostic form fixture',
            ]);
        }
        $account = DB::connection('clubunio')->table('clubora.integration_payment_accounts')->insertGetId([
            'tenant_id' => 10, 'connection_id' => $this->connections['stripe']->id,
            'provider' => 'stripe', 'mode' => 'simulation', 'external_account_id' => 'acct_synthetic_ui_diagnostics', 'status' => 'ready',
        ]);

        return DB::connection('clubunio')->table('clubora.integration_payment_events')->insertGetId([
            'tenant_id' => 10, 'connection_id' => $this->connections['stripe']->id, 'account_id' => $account,
            'provider' => 'stripe', 'mode' => 'simulation', 'event_key' => 'evt_synthetic_ui_review',
            'event_type' => 'checkout.session.completed', 'object_kind' => 'checkout', 'object_id' => 'cs_test_synthetic_ui',
            'envelope' => 'Synthetic event evidence must not be displayed', 'envelope_hash' => hash('sha256', 'synthetic-ui'),
            'status' => 'review', 'attempts' => 1, 'available_at' => now(),
        ]);
    }

    private function optionalSandboxContext(): void
    {
        if (! Route::has('clubunio.platform.integrations.sandbox')) {
            Route::post('/platform/tenants/{id}/integrations/sandbox', fn () => response()->noContent())
                ->whereNumber('id')->name('clubunio.platform.integrations.sandbox');
            app('router')->getRoutes()->refreshNameLookups();
        }
        $connections = [];
        foreach (['stripe', 'sumup', 'saferpay'] as $index => $provider) {
            $connections[$provider] = ['id' => 6001 + $index, 'provider' => $provider,
                'status' => 'ready', 'configured' => true, 'revision' => 4,
                'external_account_id' => 'synthetic-sandbox-'.$provider, 'has_webhook_secret' => $provider === 'stripe'];
        }
        $policies = [];
        foreach (['default', 'membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
            $policies[$purpose] = ['purpose' => $purpose, 'online_mode' => 'disabled', 'connection_id' => null,
                'capabilities' => ['payment.checkout.create'], 'revision' => 7,
                'preview' => ['allowed' => false, 'reason' => 'disabled', 'provider' => null, 'connection_id' => null]];
        }
        $routing = ['installed' => true, 'policies' => $policies, 'connections' => []];
        foreach ($connections as $connection) {
            $routing['connections'][] = $connection + ['name' => ['stripe' => 'Stripe', 'sumup' => 'SumUp', 'saferpay' => 'Worldline Saferpay'][$connection['provider']],
                'capabilities' => ['payment.checkout.create'], 'mode' => 'sandbox'];
        }
        // This verifies optional rendering against a synthetic view contract, not a sandbox transport.
        View::composer('clubunio.platform.integrations', function ($view) use ($connections, $routing) {
            $view->with(['sandboxAvailable' => true, 'sandboxConnections' => $connections, 'sandboxRouting' => $routing]);
        });
    }

    private function syntheticErrors(): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', new MessageBag(['reason' => 'Synthetic sandbox validation failure']));
    }

    public function test_optional_sandbox_starts_collapsed_and_never_refills_credentials(): void
    {
        $this->optionalSandboxContext();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale, '_old_input' => [
                'mode' => 'sandbox', 'provider' => 'stripe',
                'credentials' => ['api_key' => 'SYNTHETIC_PRIVATE_OLD_API_KEY', 'webhook_secret' => 'SYNTHETIC_PRIVATE_OLD_WEBHOOK'],
            ]])->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            $roots = $xpath->query('//details[contains(concat(" ",normalize-space(@class)," ")," cu-integrations-sandbox ")]');
            $this->assertSame(1, $roots->length);
            $this->assertFalse($roots->item(0)->hasAttribute('open'));
            $this->assertSame(0, $xpath->query('.//details[@open]', $roots->item(0))->length);
            $forms = $xpath->query('.//form', $roots->item(0));
            $this->assertSame(7, $forms->length);
            foreach ($forms as $form) {
                $this->assertSame(1, $xpath->query('./input[@type="hidden" and @name="mode" and @value="sandbox"]', $form)->length);
                $this->assertSame(1, $xpath->query('./input[@name="_token"]', $form)->length);
                $this->assertSame(1, $xpath->query('./input[@name="revision"]', $form)->length);
            }
            $passwords = $xpath->query('.//input[@type="password"]', $roots->item(0));
            $this->assertSame(8, $passwords->length);
            foreach ($passwords as $password) {
                $this->assertFalse($password->hasAttribute('value'));
                $this->assertSame('new-password', $password->getAttribute('autocomplete'));
            }
            $response->assertDontSee('SYNTHETIC_PRIVATE_OLD_API_KEY')->assertDontSee('SYNTHETIC_PRIVATE_OLD_WEBHOOK');
            $page = app(PlatformReactPresentation::class)->page($response->getContent(), Request::create(route('clubunio.platform.integrations', 10)));
            $this->assertStringNotContainsString('SYNTHETIC_PRIVATE_OLD_API_KEY', json_encode($page, JSON_THROW_ON_ERROR));
        }
        Http::assertNothingSent();
    }

    public function test_optional_sandbox_routing_error_opens_its_scope_without_refilling_simulation(): void
    {
        $this->optionalSandboxContext();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale, 'errors' => $this->syntheticErrors(),
                '_old_input' => ['mode' => 'sandbox', 'purpose' => 'general_invoice', 'online_mode' => 'enabled',
                    'connection_id' => 6002, 'revision' => 7, 'reason' => 'Sandbox routing input only'],
            ])->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            $this->assertSame(1, $xpath->query('//details[contains(concat(" ",normalize-space(@class)," ")," cu-integrations-sandbox ") and @open]')->length);
            $open = $xpath->query('//details[contains(@class,"cu-integrations-sandbox-routing") and @open]');
            $this->assertSame(1, $open->length);
            $this->assertSame(1, $xpath->query('.//input[@name="purpose" and @value="general_invoice"]', $open->item(0))->length);
            $this->assertSame(1, $xpath->query('.//select[@name="connection_id"]/option[@value="6002" and @selected]', $open->item(0))->length);
            $this->assertSame(1, $xpath->query('.//input[@name="reason" and @value="Sandbox routing input only"]', $open->item(0))->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-routing") and not(contains(@class,"cu-integrations-sandbox-routing")) and @open]')->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]')->length);
            $simulation = $xpath->query('//form[@data-payment-routing-form and not(input[@name="mode" and @value="sandbox"])]');
            $this->assertSame(4, $simulation->length);
            foreach ($simulation as $form) {
                $this->assertSame(0, $xpath->query('.//input[@name="reason" and string-length(@value)>0]', $form)->length);
                $this->assertSame(0, $xpath->query('.//select[@name="connection_id"]/option[@value="6002"]', $form)->length);
                $this->assertSame(1, $xpath->query('.//select[@name="online_mode"]/option[@value="disabled" and @selected]', $form)->length);
            }
        }
        Http::assertNothingSent();
    }

    public function test_optional_sandbox_provider_error_never_opens_or_refills_matching_simulation_provider(): void
    {
        $this->optionalSandboxContext();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale, 'errors' => $this->syntheticErrors(),
                '_old_input' => ['mode' => 'sandbox', 'provider' => 'stripe', 'status' => 'disabled', 'revision' => 4,
                    'reason' => 'Sandbox provider input only', 'credentials' => ['api_key' => 'SYNTHETIC_SECRET_NOT_REFILLED']],
            ])->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            $this->assertSame(1, $xpath->query('//details[contains(concat(" ",normalize-space(@class)," ")," cu-integrations-sandbox ") and @open]')->length);
            $providers = $xpath->query('//details[contains(@class,"cu-integrations-sandbox-provider") and @open]');
            $this->assertSame(1, $providers->length);
            $this->assertSame(1, $xpath->query('.//form/input[@name="provider" and @value="stripe"]', $providers->item(0))->length);
            $this->assertSame(1, $xpath->query('.//input[@name="reason" and @value="Sandbox provider input only"]', $providers->item(0))->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]')->length);
            $simulation = $xpath->query('//details[contains(@class,"cu-integrations-provider") and not(contains(@class,"cu-integrations-sandbox-provider"))]');
            $this->assertSame(7, $simulation->length);
            foreach ($simulation as $details) {
                $this->assertFalse($details->hasAttribute('open'));
                $this->assertSame(0, $xpath->query('.//input[@name="reason" and string-length(@value)>0]', $details)->length);
            }
            $this->assertSame(1, $xpath->query('//form[not(input[@name="mode" and @value="sandbox"]) and input[@name="provider" and @value="stripe"]]//select[@name="status"]/option[@value="ready" and @selected]')->length);
            foreach ($xpath->query('//input[@type="password"]') as $password) $this->assertFalse($password->hasAttribute('value'));
            $response->assertDontSee('SYNTHETIC_SECRET_NOT_REFILLED');
        }
        Http::assertNothingSent();
    }

    public function test_compact_routing_and_provider_categories_are_collapsed_in_both_languages(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            $routing = $xpath->query('//details[contains(@class,"cu-integrations-routing")]');
            $this->assertSame(4, $routing->length);
            foreach ($routing as $details) {
                $this->assertFalse($details->hasAttribute('open'));
                $this->assertSame(1, $xpath->query('./summary[contains(@class,"cu-integrations-summary")]', $details)->length);
                $this->assertSame(1, $xpath->query('.//form[@data-payment-routing-form]', $details)->length);
                $this->assertSame(1, $xpath->query('./summary//*[contains(@class,"cu-integrations-value")]', $details)->length);
            }
            foreach (['payments', 'accounting'] as $category) {
                $groups = $xpath->query('//section[@aria-labelledby="integrations-'.$category.'"]');
                $this->assertSame(1, $groups->length);
                $this->assertSame(Lang::get('integrations.connection_groups.'.$category, [], $locale), trim($xpath->query('//*[@id="integrations-'.$category.'"]')->item(0)->textContent));
            }
            $this->assertSame(5, $xpath->query('//section[@aria-labelledby="integrations-payments"]//details[contains(@class,"cu-integrations-provider")]')->length);
            $this->assertSame(2, $xpath->query('//section[@aria-labelledby="integrations-accounting"]//details[contains(@class,"cu-integrations-provider")]')->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]')->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-diagnostics") and @open]')->length);
            $response->assertSee(Lang::get('payment_routing.purposes.membership_fee', [], $locale))
                ->assertSee(Lang::get('payment_routing.purposes.sponsor_run', [], $locale));
        }
        Http::assertNothingSent();
    }

    public function test_closed_sections_preserve_provider_routing_and_diagnostic_forms_and_csrf(): void
    {
        $event = $this->diagnostics();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            foreach (['default', 'membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
                $forms = $xpath->query('//form[@action="'.route('clubunio.platform.integrations.payment-routing', 10).'"][input[@name="purpose" and @value="'.$purpose.'"]]');
                $this->assertSame(1, $forms->length);
                $this->assertSame(1, $xpath->query('./input[@name="revision" and @value="0"]', $forms->item(0))->length);
            }
            foreach (['raisenow', 'stripe', 'payrexx', 'sumup', 'saferpay', 'bexio', 'erpnext'] as $provider) {
                $forms = $xpath->query('//form[@action="'.route('clubunio.platform.integrations', 10).'"][input[@name="provider" and @value="'.$provider.'"]]');
                $this->assertSame(1, $forms->length);
                $revision = $this->connections[$provider]->revision ?? 0;
                $this->assertSame(1, $xpath->query('./input[@name="revision" and @value="'.$revision.'"]', $forms->item(0))->length);
                $this->assertSame(1, $xpath->query('./input[@name="mode" and @value="simulation"]', $forms->item(0))->length);
                $category = in_array($provider, ['bexio', 'erpnext'], true) ? 'accounting' : 'payments';
                $this->assertSame(1, $xpath->query('ancestor::section[@aria-labelledby="integrations-'.$category.'"]', $forms->item(0))->length);
            }
            foreach (['raisenow-simulation', 'saferpay-simulation', 'events-simulation'] as $action) {
                $this->assertGreaterThan(0, $xpath->query('//form[@action="'.route('clubunio.platform.integrations.'.$action, 10).'"]')->length);
            }
            $this->assertSame(1, $xpath->query('//form[@action="'.route('clubunio.platform.integrations.events-replay', [10, $event]).'"]')->length);
            $diagnostics = $xpath->query('//details[contains(@class,"cu-integrations-diagnostics")]');
            $this->assertGreaterThanOrEqual(4, $diagnostics->length);
            foreach ($diagnostics as $details) $this->assertFalse($details->hasAttribute('open'));
            foreach ($xpath->query('//form[@method="post"]') as $form) {
                $tokens = $xpath->query('./input[@name="_token" and @type="hidden"]', $form);
                $this->assertSame(1, $tokens->length);
                $this->assertNotSame('', $tokens->item(0)->getAttribute('value'));
            }
            $response->assertDontSee('Synthetic event evidence must not be displayed');
        }
        Http::assertNothingSent();
    }

    public function test_routing_validation_opens_only_affected_rule_and_preserves_submitted_values(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            foreach (['default', 'membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
                $this->withSession(['clubunio.locale' => $locale])->from('/platform/tenants/10/integrations')
                    ->post($this->endpoint(), $this->input(['purpose' => $purpose, 'reason' => 'short']))
                    ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHasErrors('reason');
                $response = $this->get('/platform/tenants/10/integrations')->assertOk();
                $xpath = $this->document($response->getContent());
                $open = $xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]');
                $this->assertSame(1, $open->length);
                $this->assertSame(1, $xpath->query('.//form/input[@name="purpose" and @value="'.$purpose.'"]', $open->item(0))->length);
                $this->assertSame(1, $xpath->query('.//input[@name="reason" and @value="short"]', $open->item(0))->length);
                $this->assertSame(1, $xpath->query('.//select[@name="connection_id"]/option[@value="'.$this->connections['stripe']->id.'" and @selected]', $open->item(0))->length);
                $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]')->length);
            }
        }
        Http::assertNothingSent();
    }

    public function test_provider_validation_opens_only_affected_provider_and_keeps_routing_closed(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            foreach (['stripe', 'bexio'] as $provider) {
                $this->withSession(['clubunio.locale' => $locale])->from('/platform/tenants/10/integrations')
                    ->post('/platform/tenants/10/integrations', ['provider' => $provider, 'mode' => 'simulation',
                        'status' => 'ready', 'revision' => $this->connections[$provider]->revision, 'reason' => 'short'])
                    ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHasErrors('reason');
                $response = $this->get('/platform/tenants/10/integrations')->assertOk();
                $xpath = $this->document($response->getContent());
                $open = $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]');
                $this->assertSame(1, $open->length);
                $this->assertSame(1, $xpath->query('.//form/input[@name="provider" and @value="'.$provider.'"]', $open->item(0))->length);
                $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]')->length);
                $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-diagnostics") and @open]')->length);
            }
        }
        Http::assertNothingSent();
    }

    public function test_react_protocol_preserves_compact_sections_styles_forms_and_error_open_state(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $this->withSession(['clubunio.locale' => $locale])->from('/platform/tenants/10/integrations')
                ->post($this->endpoint(), $this->input(['purpose' => 'sponsor_run', 'reason' => 'short']))
                ->assertSessionHasErrors('reason');
            $response = $this->get('/platform/tenants/10/integrations')->assertOk();
            $page = app(PlatformReactPresentation::class)->page($response->getContent(), Request::create(route('clubunio.platform.integrations', 10)));
            $nodes = $this->nodes($page['tree']);
            $routing = array_values(array_filter($nodes, fn ($node) => $node['tag'] === 'details'
                && str_contains($node['attrs']['class'] ?? '', 'cu-integrations-routing')));
            $this->assertCount(4, $routing);
            $open = array_values(array_filter($routing, fn ($node) => array_key_exists('open', $node['attrs'])));
            $this->assertCount(1, $open);
            $this->assertStringContainsString('sponsor_run', json_encode($open[0], JSON_THROW_ON_ERROR));
            $forms = array_values(array_filter($nodes, fn ($node) => $node['tag'] === 'form' && isset($node['attrs']['data-payment-routing-form'])));
            $this->assertCount(4, $forms);
            foreach ($forms as $form) {
                $fields = array_column(array_column(array_filter($this->nodes($form['children']), fn ($node) => $node['tag'] === 'input'), 'attrs'), 'name');
                foreach (['_token', 'purpose', 'revision'] as $field) $this->assertContains($field, $fields);
            }
            $this->assertSame($locale, $page['locale']);
            foreach (['clubunio-owner.css', 'clubunio-integrations.css'] as $stylesheet) {
                $this->assertNotEmpty(array_filter($page['styles'], fn ($url) => parse_url($url, PHP_URL_PATH) === '/css/'.$stylesheet));
            }
            $this->assertStringNotContainsString('<script', json_encode($page['tree'], JSON_THROW_ON_ERROR));
        }
        Http::assertNothingSent();
    }

    public function test_unscoped_diagnostic_validation_keeps_all_relevant_forms_visible(): void
    {
        $event = $this->diagnostics();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            foreach ([
                [route('clubunio.platform.integrations.events-replay', [10, $event]), ['reason' => 'short'], 'reason'],
                [route('clubunio.platform.integrations.raisenow-simulation', 10), ['scenario' => 'invalid'], 'scenario'],
            ] as [$endpoint, $input, $field]) {
                $this->withSession(['clubunio.locale' => $locale])->from('/platform/tenants/10/integrations')
                    ->post($endpoint, $input)->assertRedirect('/platform/tenants/10/integrations')->assertSessionHasErrors($field);
                $response = $this->get('/platform/tenants/10/integrations')->assertOk();
                $xpath = $this->document($response->getContent());
                $this->assertSame(4, $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]')->length);
                $this->assertSame(4, $xpath->query('//details[contains(@class,"cu-integrations-diagnostics") and @open]')->length);
                $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]')->length);
                // A replay form must not remain hidden by a second, nested disclosure.
                $histories = $xpath->query('//details[contains(@class,"cu-integrations-event-history")]');
                foreach ($histories as $history) $this->assertTrue($history->hasAttribute('open'));
                $replay = $xpath->query('//form[@action="'.route('clubunio.platform.integrations.events-replay', [10, $event]).'"]');
                $this->assertSame(1, $replay->length);
                $this->assertSame(0, $xpath->query('ancestor::details[not(@open)]', $replay->item(0))->length);
            }
        }
        Http::assertNothingSent();
    }

    public function test_scoped_diagnostic_validation_opens_only_its_provider_and_diagnostics(): void
    {
        $this->diagnostics();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $this->withSession(['clubunio.locale' => $locale])->from('/platform/tenants/10/integrations')
                ->post(route('clubunio.platform.integrations.events-simulation', 10), ['provider' => 'stripe', 'scenario' => 'invalid'])
                ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHasErrors('scenario');
            $response = $this->get('/platform/tenants/10/integrations')->assertOk();
            $xpath = $this->document($response->getContent());
            $providers = $xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]');
            $this->assertSame(1, $providers->length);
            $this->assertSame(1, $xpath->query('.//form[input[@name="provider" and @value="stripe"] and @action="'.route('clubunio.platform.integrations', 10).'"]', $providers->item(0))->length);
            $this->assertSame(1, $xpath->query('//details[contains(@class,"cu-integrations-diagnostics") and @open]')->length);
            $this->assertSame(0, $xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]')->length);
        }
        Http::assertNothingSent();
    }

    public function test_both_languages_show_all_purposes_and_safe_effective_configuration(): void
    {
        $this->connections['stripe']->forceFill(['credentials' => ['token' => 'synthetic-private-token']])->save();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')
                ->assertOk()->assertHeader('Content-Language', $locale)
                ->assertSee(Lang::get('payment_routing.title', [], $locale))
                ->assertSee(Lang::get('payment_routing.accounting_independent', [], $locale))
                ->assertDontSee('synthetic-private-token')->assertDontSee('payment_routing.reasons.');
            foreach (['default', 'membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
                $response->assertSee(Lang::get('payment_routing.purposes.'.$purpose, [], $locale))
                    ->assertSee('name="purpose" value="'.$purpose.'"', false);
            }
            $response->assertDontSee(Lang::get('payment_routing.connection_option', ['provider' => 'SumUp',
                'id' => $this->connections['foreign']->id, 'status' => Lang::get('integrations.ready', [], $locale)], $locale));
        }
        Http::assertNothingSent();
    }

    public function test_platform_can_save_independent_rules_and_preview_inheritance_and_explicit_off(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach ([
            ['purpose' => 'default'],
            ['purpose' => 'membership_fee', 'online_mode' => 'disabled', 'connection_id' => null],
            ['purpose' => 'general_invoice', 'online_mode' => 'inherit', 'connection_id' => null],
            ['purpose' => 'sponsor_run', 'connection_id' => $this->connections['payrexx']->id],
        ] as $rule) {
            $this->post($this->endpoint(), $this->input($rule))->assertRedirect('/platform/tenants/10/integrations')
                ->assertSessionHas('payment_routing_saved', true);
        }
        $routing = app(PaymentRouting::class);
        $this->assertFalse($routing->resolve(10, 'membership_fee')['allowed']);
        $this->assertSame($this->connections['stripe']->id, $routing->resolve(10, 'general_invoice')['connection']->id);
        $this->assertSame($this->connections['payrexx']->id, $routing->resolve(10, 'sponsor_run')['connection']->id);
        $this->get('/platform/tenants/10/integrations')->assertOk()->assertSee(trans('payment_routing.saved'))
            ->assertSee(trans('payment_routing.reasons.disabled'))
            ->assertSee(trans('payment_routing.effective_provider', ['provider' => 'Stripe', 'id' => $this->connections['stripe']->id]))
            ->assertSee(trans('payment_routing.effective_provider', ['provider' => 'Payrexx', 'id' => $this->connections['payrexx']->id]));
        $this->assertSame('ready', $this->connections['bexio']->fresh()->status);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_route_requires_platform_rights_and_rejects_untrusted_context(): void
    {
        $this->post($this->endpoint(), $this->input())->assertRedirect();
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($this->endpoint(), $this->input())->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['tenant_id', 'provider', 'mode', 'amount_minor', 'capabilities', 'credentials'] as $field) {
            $this->post($this->endpoint(), $this->input([$field => 'untrusted']))->assertUnprocessable();
        }
        $this->assertFalse(app(PaymentRouting::class)->resolve(10, 'general_invoice')['allowed']);
        config(['clubunio-integration-platform.enabled' => false]);
        $this->post($this->endpoint(), $this->input())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_foreign_accounting_targets_and_stale_revisions_cannot_override_a_rule(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['foreign', 'bexio'] as $target) {
            $this->postJson($this->endpoint(), $this->input(['connection_id' => $this->connections[$target]->id]))->assertUnprocessable();
        }
        $this->post($this->endpoint(), $this->input())->assertRedirect('/platform/tenants/10/integrations');
        $this->post($this->endpoint(), $this->input(['online_mode' => 'disabled', 'connection_id' => null]))->assertStatus(409);
        $this->assertSame($this->connections['stripe']->id, app(PaymentRouting::class)->resolve(10, 'general_invoice')['connection']->id);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->post($this->endpoint(), $this->input(['online_mode' => 'disabled', 'connection_id' => null, 'revision' => 1]))->assertForbidden();
        Http::assertNothingSent();
    }
}
