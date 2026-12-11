<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\{DB, Http, Route};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** A secret-bearing DTO boundary double; authorization/routing/rendering remain real. */
final class AccountingUiContract
{
    // Longer than asset mtimes: the former 9002 canary also matched ?v=1796990022.
    public const OTHER_TENANT_REVISION = 900200900200;
    public array $reads = [];
    public array $adoptions = [];
    public bool $selected = true;
    public bool $installed = true;
    public bool $validationFailure = false;
    public bool $changed = true;
    public array $transactionLevels = [];
    public int $platformReads = 0;
    public function available(): bool { return true; }
    public function installed(): bool { return $this->installed; }
    public function configuration(int $tenant): array
    {
        $this->reads[] = $tenant;
        $rows = [];
        foreach (['bexio', 'erpnext'] as $provider) {
            $selected = $provider === 'bexio' && $this->selected;
            $rows[$provider] = ['provider' => $provider, 'mode' => 'accounting',
                'selected' => $selected, 'adopted' => $selected,
                'status' => $selected ? ($tenant === 10 ? 'ready' : 'stale') : 'unconfigured',
                'revision' => $tenant === 10 ? 3 : self::OTHER_TENANT_REVISION, 'source_type' => 'tenant_settings',
                'source_managed' => true, 'source_available' => $selected,
                'reference_valid' => $selected && $tenant === 10,
                'verification' => 'local_reference', 'reason' => null, 'connection_id' => 33,
                // Neither optional secret fields nor whole DTOs may be rendered.
                'api_key' => 'DTO_PRIVATE_CANARY', 'credentials' => ['token' => 'DTO_PRIVATE_CANARY']];
        }
        return $rows;
    }
    public function platformConfiguration(): array
    {
        $this->platformReads++;
        return (new AccountingConnections)->platformConfiguration();
    }
    public function adopt(Account $actor, int $tenant, string $reason): array
    {
        $this->adoptions[] = [$actor->id, $tenant, $reason];
        $this->transactionLevels[] = DB::connection('clubunio')->transactionLevel();
        if ($this->validationFailure) {
            throw ValidationException::withMessages(['accounting' => trans('accounting_integrations.errors.invalid_source')]);
        }
        return ['provider' => $this->selected ? 'bexio' : null, 'changed' => $this->selected && $this->changed, 'adopted' => $this->selected, 'connection_id' => $this->selected ? 33 : null];
    }
}

final class AccountingIntegrationsUiTest extends TestCase
{
    private AccountingUiContract $accounting;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'app.url' => 'https://app.clubunio.com', 'app.debug' => false,
            'clubunio-integration-platform.enabled' => true,
            // Forging this old flag must not reopen simulation on a PROD host.
            'clubunio-integration-platform.development' => true,
            'clubunio-accounting-framework.enabled' => true,
            'clubunio-payment-sandbox.enabled' => false,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-verein-oidc.only' => false,
            'clubunio-support.enabled' => false,
            'clubunio-owner-erpnext.enabled' => true,
            'clubunio-owner-erpnext.origin' => 'https://erp.platform.example',
            'clubunio-owner-erpnext.namespace' => 'platform-owner',
            'clubunio-owner-erpnext.api_key' => 'OWNER_PRIVATE_KEY_CANARY',
            'clubunio-owner-erpnext.api_secret' => 'OWNER_PRIVATE_SECRET_CANARY']);
        $this->app->instance('env', 'production');
        \Illuminate\Support\Facades\URL::forceRootUrl('https://app.clubunio.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.tenant_domains(id integer PRIMARY KEY,tenant_id integer,host text,active boolean,ownership_verified boolean,dns_verified boolean,tls_verified boolean);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club administrator');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');
SQL);
        foreach (['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts'] as $migration) {
            (require database_path('clubunio/'.$migration.'.php'))->up();
        }
        $this->withSession(['_token' => 'synthetic-accounting-csrf']);
        $this->withHeader('X-CSRF-TOKEN', 'synthetic-accounting-csrf');
        $this->accounting = new AccountingUiContract;
        $this->app->instance(AccountingConnections::class, $this->accounting);
        Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
    }
    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }
    private function owner(): void { $this->actingAs(Account::findOrFail(1), 'clubunio'); }
    private function endpoint(int $tenant = 10): string { return '/platform/tenants/'.$tenant.'/integrations/accounting/adopt'; }
    private function xpath(string $html): \DOMXPath
    {
        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        return new \DOMXPath($doc);
    }
    public function test_production_accounting_page_is_read_only_scoped_bilingual_and_secret_free(): void
    {
        $this->owner();
        foreach (['de', 'en'] as $locale) {
            DB::connection('clubunio')->enableQueryLog();
            $response = $this->withSession(['clubunio.locale' => $locale, '_old_input' => [
                'credentials' => ['token' => 'OLD_PRIVATE_CANARY']]])->get('/platform/tenants/10/integrations')
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $response->assertSee(trans('accounting_integrations.title', [], $locale))
                ->assertSee(trans('accounting_integrations.platform.title', [], $locale))
                ->assertSee(trans('accounting_integrations.verification', [], $locale))
                ->assertSee('https://erp.platform.example')->assertSee('platform-owner')
                ->assertDontSee('DTO_PRIVATE_CANARY')->assertDontSee('OLD_PRIVATE_CANARY')
                ->assertDontSee('OWNER_PRIVATE_KEY_CANARY')->assertDontSee('OWNER_PRIVATE_SECRET_CANARY')
                ->assertDontSee((string) AccountingUiContract::OTHER_TENANT_REVISION);
            $xp = $this->xpath($response->getContent());
            $this->assertSame(1, $xp->query('//*[@data-accounting-connections]')->length);
            $this->assertSame(1, $xp->query('//*[@data-accounting-platform-scope]')->length);
            $this->assertSame(0, $xp->query('//*[@data-accounting-platform-scope]//form')->length);
            $this->assertSame(0, $xp->query('//input[@type="password"]')->length);
            $this->assertSame(0, $xp->query('//form[contains(@action,"/payment-routing") or contains(@action,"/simulation") or contains(@action,"/sandbox")]')->length);
            $names = []; foreach ($xp->query('//form[@data-accounting-adopt]//input') as $input) $names[] = $input->getAttribute('name');
            $this->assertSame(['_token', 'reason'], $names);
            foreach (DB::connection('clubunio')->getQueryLog() as $query) {
                $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace|alter|create)\b/i', $query['query']);
            }
            DB::connection('clubunio')->disableQueryLog();
        }
        $this->assertSame([10, 10], $this->accounting->reads);
        $this->assertSame([], $this->accounting->adoptions);
        $this->get('/platform/tenants/20/integrations')->assertOk()->assertSee((string) AccountingUiContract::OTHER_TENANT_REVISION);
        $this->assertSame([10, 10, 20], $this->accounting->reads);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        Http::assertNothingSent();
    }
    public function test_accounting_is_independent_of_payment_schema_and_owner_erpnext_is_not_a_tenant_assignment(): void
    {
        DB::connection('clubunio')->unprepared('DROP TABLE clubora.integration_payment_attempts');
        $this->accounting->selected = false;
        $this->owner();
        $response = $this->get('/platform/tenants/10/integrations')->assertOk();
        $xp = $this->xpath($response->getContent());
        $this->assertSame(1, $xp->query('//*[@data-accounting-platform-scope]')->length);
        $this->assertSame(0, $xp->query('//form[@data-accounting-adopt]')->length);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_connections')->count());
        Http::assertNothingSent();
    }
    public function test_adoption_is_platform_only_reason_only_and_tenant_scoped(): void
    {
        $this->actingAs(Account::findOrFail(2), 'clubunio')->get('/platform/tenants/10/integrations')->assertForbidden();
        $this->post($this->endpoint(), ['reason' => 'Explicit local reference review'])->assertForbidden();
        $this->assertSame([], $this->accounting->adoptions);
        $this->owner();
        $this->get($this->endpoint())->assertStatus(405);
        $this->post($this->endpoint(999), ['reason' => 'Explicit local reference review'])->assertNotFound();
        foreach ([['provider' => 'erpnext'], ['tenant_id' => 20], ['credentials' => ['api_key' => 'PRIVATE_POST']], ['mode' => 'accounting']] as $extra) {
            $this->post($this->endpoint(), $extra + ['reason' => 'Explicit local reference review'])->assertStatus(422);
        }
        $this->assertSame([], $this->accounting->adoptions);
        $this->post($this->endpoint(20), ['reason' => 'Explicit local reference review'])
            ->assertRedirect('/platform/tenants/20/integrations')->assertSessionHas('accounting_result', 'adopted');
        $this->assertSame([[1, 20, 'Explicit local reference review']], $this->accounting->adoptions);
        Http::assertNothingSent();
    }
    public function test_accounting_optin_and_revocation_close_the_action(): void
    {
        $this->owner();
        config(['clubunio-accounting-framework.enabled' => false]);
        $this->get('/platform/tenants/10/integrations')->assertOk()->assertDontSee('data-accounting-connections', false)->assertDontSee('platform-owner');
        $this->post($this->endpoint(), ['reason' => 'Explicit local reference review'])->assertNotFound();
        $this->assertSame([], $this->accounting->reads);
        config(['clubunio-accounting-framework.enabled' => true]);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->post($this->endpoint(), ['reason' => 'Explicit local reference review'])->assertForbidden();
        $this->assertSame([], $this->accounting->adoptions);
    }
    public function test_production_cannot_invoke_hidden_simulations_or_sandbox(): void
    {
        $this->owner();
        foreach (['', '/payment-routing', '/events/simulation', '/events/1/replay', '/raisenow/simulation', '/saferpay/simulation', '/sandbox'] as $suffix) {
            $this->post('/platform/tenants/10/integrations'.$suffix, [])->assertNotFound();
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_connections')->count());
        Http::assertNothingSent();
    }
    public function test_explicit_recheck_is_audited_inside_outer_transaction_without_changing_binding(): void
    {
        $this->owner();
        $this->accounting->changed = false;
        DB::connection('clubunio')->table('clubora.integration_connections')->insert([
            'id' => 33, 'tenant_id' => 10, 'provider' => 'bexio', 'mode' => 'accounting',
            'status' => 'ready', 'revision' => 7, 'updated_by' => 1,
        ]);
        $before = (array) DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 33)->first();
        $this->post($this->endpoint(), ['reason' => 'Explicit unchanged reference review'])
            ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHas('accounting_result', 'checked');
        $audit = DB::connection('clubunio')->table('clubora.platform_changes')->sole();
        $this->assertSame('integration.accounting.recheck', $audit->action);
        $this->assertEquals(1, $audit->actor_id);
        $this->assertEquals(10, $audit->tenant_id);
        $this->assertSame(['connection_id' => 33, 'provider' => 'bexio', 'mode' => 'accounting',
            'verification' => 'local_reference', 'reason' => 'Explicit unchanged reference review'], json_decode($audit->details, true));
        $this->assertSame($before, (array) DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 33)->first());
        $this->assertGreaterThanOrEqual(1, $this->accounting->transactionLevels[0]);
        $this->accounting->selected = false;
        $this->post($this->endpoint(), ['reason' => 'Explicit review with no selected provider'])
            ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHas('accounting_result', 'no_provider');
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        Http::assertNothingSent();
    }

    public function test_validation_retains_only_reason_and_owner_disabled_state_is_local(): void
    {
        $this->owner(); $this->accounting->validationFailure = true;
        $this->post($this->endpoint(), ['reason' => 'Explicit local reference review'])->assertRedirect('/platform/tenants/10/integrations')->assertSessionHasErrors('accounting');
        $this->assertSame(['reason' => 'Explicit local reference review', '_accounting_form' => true], session()->getOldInput());
        config(['clubunio-owner-erpnext.enabled' => false, 'clubunio-owner-erpnext.api_key' => null, 'clubunio-owner-erpnext.api_secret' => null]);
        $response = $this->get('/platform/tenants/10/integrations')->assertOk()->assertSee(trans('accounting_integrations.platform.disabled'));
        $xp = $this->xpath($response->getContent());
        $this->assertSame(1, $xp->query('//*[@data-accounting-connections]//details[@open]')->length);
        $this->assertSame(0, $xp->query('//*[@data-accounting-platform-scope]//form')->length);
        Http::assertNothingSent();
    }
}
