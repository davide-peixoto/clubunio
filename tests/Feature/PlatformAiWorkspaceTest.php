<?php

namespace Tests\Feature;

use App\ClubUnio\Http\{PlatformAiBillingController, PlatformAiWorkspaceController};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{PlatformAiBilling, TenantAiPolicy, PlatformOpenAiCosts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Http, Route};
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PlatformAiWorkspaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-platform-oidc.enabled' => false, 'clubunio-platform-oidc.legacy_allowed' => true,
            'clubunio-support.enabled' => false, 'clubunio-tenant-ai.enabled' => true]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer primary key,active boolean,api_only boolean,display_name text)',
            'platform_admins (account_id integer primary key,active boolean)',
            'tenants (id integer primary key,name text)',
            'platform_changes (id integer primary key,actor_id integer,tenant_id integer,action text,details text)',
            'tenant_ai_connections (tenant_id integer primary key,mode text,project_id text,encrypted_key text,key_hash text,enabled boolean,privacy_reviewed boolean,verified_fingerprint text,monthly_limit_microusd integer)',
            'tenant_ai_usage (id text primary key,tenant_id integer,task text,feature text,mode text,project_id text,model text,state text,reserved_microusd integer,actual_microusd integer,input_tokens integer,output_tokens integer,search_calls integer,created_at text)',
            'tenant_ai_stores (id integer primary key,tenant_id integer,state text,usage_bytes integer)',
            'platform_ai_policies (feature text primary key,enabled boolean,privacy_reviewed boolean,revision integer,actor_id integer,updated_at text)',
            'tenant_ai_policies (tenant_id integer,feature text,enabled boolean,audience text,roles text,revision integer,updated_at text)',
            'platform_ai_tariffs (id integer primary key,tenant_id integer,revision integer,effective_month text,currency text,markup_bps integer,included_microusd integer,fx_chf_per_usd_ppm integer,fx_source text,actor_id integer,reason text,created_at text,unique(tenant_id,revision),unique(tenant_id,effective_month))',
            'platform_ai_reconciliations (id integer primary key,tenant_id integer,month text,provider_reference text,evidence_sha256 text,usage_microusd integer,storage_microusd integer,snapshot text,fingerprint text,actor_id integer,reason text,created_at text,unique(tenant_id,month))',
            'platform_ai_billing_previews (id integer primary key,tenant_id integer,month text,tariff_id integer,reconciliation_id integer,currency text,total_minor integer,snapshot text,fingerprint text,actor_id integer,created_at text,unique(tenant_id,month))',
            'platform_ai_invoice_deliveries (preview_id integer primary key,tenant_id integer,origin text,reference text,customer_id text,company text,item_code text,status text,lease_id text,invoice_id text,actor_id integer,created_at text,updated_at text)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.accounts')->insert([['id' => 1, 'active' => true, 'api_only' => false, 'display_name' => 'Synthetic Operator'],
            ['id' => 2, 'active' => true, 'api_only' => false, 'display_name' => 'Synthetic Club Admin']]);
        $db->table('clubora.platform_admins')->insert(['account_id' => 1, 'active' => true]);
        $db->table('clubora.tenants')->insert(['id' => 10, 'name' => 'Synthetic Club']);
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id' => 10, 'mode' => 'clubunio', 'project_id' => 'proj_synthetic',
            'encrypted_key' => 'DO-NOT-RENDER-ENCRYPTED-KEY', 'key_hash' => 'DO-NOT-RENDER-KEY-HASH', 'enabled' => true,
            'privacy_reviewed' => true, 'verified_fingerprint' => 'DO-NOT-RENDER-FINGERPRINT', 'monthly_limit_microusd' => 30000000]);
        $this->travelTo(now()->setDate(2026, 12, 10));
        Http::preventStrayRequests();
        Route::middleware('web')->group(base_path('routes/clubunio-platform-ai.php'));
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag));
    }

    protected function tearDown(): void
    {
        $this->travelBack(); DB::purge('clubunio'); parent::tearDown();
    }

    private function request(string $method, string $url, array $input = [], int $accountId = 1): Request
    {
        $request = Request::create($url, $method, $input);
        $request->setLaravelSession(app('session')->driver());
        app()->instance('request', $request);
        $request->setUserResolver(fn () => Account::findOrFail($accountId));
        return $request;
    }

    private function billing(string $method = 'GET', array $input = [], int $accountId = 1)
    {
        return app(PlatformAiBillingController::class)($this->request($method, '/platform/tenants/10/ai-billing', $input + ['month' => '2026-11'], $accountId),
            Tenant::findOrFail(10), app(PlatformAiBilling::class));
    }

    private function providerFixture(): void
    {
        $db = DB::connection('clubunio');
        foreach ([
            'platform_openai_costs_connection (id integer primary key,encrypted_key text,key_hash text,enabled integer,revision integer,actor_id integer,updated_at text)',
            'platform_openai_cost_statements (id integer primary key autoincrement,tenant_id integer,month text,project_id text,currency text,total_usd text,total_microusd integer,has_credits integer,fingerprint text,snapshot text,actor_id integer,created_at text)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
    }

    private function provider(array $input, int $accountId = 1)
    {
        return app(PlatformAiWorkspaceController::class)->provider(
            $this->request('POST', '/platform/ai/provider', $input, $accountId), app(PlatformOpenAiCosts::class));
    }

    private function inputValue(string $html, string $name): string
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try { $document->loadHTML($html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $nodes = (new \DOMXPath($document))->query('//input[@name="'.$name.'"]');
        $this->assertCount(1, $nodes);
        return $nodes->item(0)->getAttribute('value');
    }

    /** Synthetic, self-contained HTML for offline Chrome visual CI; no live app access. */
    private function exportVisual(string $name, string $html): void
    {
        $target = getenv('CLUBUNIO_AI_VISUAL_DIR');
        if (!$target) return;
        $target = str_replace('\\', '/', $target);
        if (!preg_match('~^(?:[A-Za-z]:/|/)~', $target)) $target = str_replace('\\', '/', base_path($target));
        $allowed = rtrim(str_replace('\\', '/', storage_path('framework/testing')), '/').'/';
        $this->assertStringStartsWith(strtolower($allowed), strtolower(rtrim($target, '/').'/'));
        $this->assertNotContains('..', explode('/', $target));
        if (!is_dir($target)) mkdir($target, 0755, true);
        $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html);
        $html = preg_replace_callback('~<link\b[^>]*rel="stylesheet"[^>]*href="([^"]+)"[^>]*>~i', function ($match) {
            $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
            $file = realpath(public_path(ltrim((string) $path, '/')));
            $public = realpath(public_path()).DIRECTORY_SEPARATOR;
            $this->assertTrue($file !== false && str_starts_with(strtolower($file), strtolower($public)) && str_ends_with($file, '.css'));
            $css = file_get_contents($file);
            $css = preg_replace('~@import\s+[^;]+;~i', '', $css);
            $css = preg_replace('~url\([^)]*(?:https?:|//)[^)]*\)~i', 'none', $css);
            return '<style>'.$css.'</style>';
        }, $html);
        $html = preg_replace_callback('~<img\b([^>]*?)src="([^"]+)"([^>]*)>~i', function ($match) {
            $path = parse_url(html_entity_decode($match[2]), PHP_URL_PATH);
            $file = realpath(public_path(ltrim((string) $path, '/')));
            $public = realpath(public_path()).DIRECTORY_SEPARATOR;
            $this->assertTrue($file !== false && str_starts_with(strtolower($file), strtolower($public)) && str_ends_with($file, '.svg'));
            return '<img'.$match[1].'src="data:image/svg+xml;base64,'.base64_encode(file_get_contents($file)).'"'.$match[3].'>';
        }, $html);
        $html = preg_replace('~<link\b[^>]*>~i', '', $html);
        $html = preg_replace('~\b(?:href|action)="https?://[^"]*"~i', 'href="#"', $html);
        $this->assertStringNotContainsString('<script', $html);
        file_put_contents(rtrim($target, '/').'/'.$name.'.html', $html);
    }

    public function test_workspace_and_billing_render_both_languages_without_credentials(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $response = app(PlatformAiWorkspaceController::class)->index($this->request('GET', '/platform/ai', ['month' => '2026-11']), app(TenantAiPolicy::class));
            $html = $response->getContent();
            $this->assertStringContainsString(e(trans('ai_platform.title')), $html);
            $this->assertStringContainsString('proj_synthetic', $html);
            $this->assertStringContainsString('name="feature"', $html);
            $this->assertStringNotContainsString('DO-NOT-RENDER', $html);
            $this->assertStringNotContainsString('ai_platform.features.', $html);
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->exportVisual('ai-workspace-'.$locale, $html);
            $html = $this->billing()->getContent();
            $this->assertStringContainsString(e(trans('ai_platform.costs')), $html);
            $this->assertStringContainsString('name="environment_allocation_reviewed"', $html);
            $this->assertStringNotContainsString('ai_platform.billing.', $html);
            $this->assertStringNotContainsString('DO-NOT-RENDER', $html);
            $this->exportVisual('ai-billing-'.$locale, $html);
        }
        Http::assertNothingSent();
    }

    public function test_non_platform_actor_cannot_render_or_change_billing(): void
    {
        foreach (['GET', 'POST'] as $method) {
            try { $this->billing($method, ['operation' => 'tariff'], 2); $this->fail('Club actor accepted'); }
            catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->count());
        Http::assertNothingSent();
    }

    public function test_policy_form_persists_and_stale_revision_is_rejected(): void
    {
        $controller = app(PlatformAiWorkspaceController::class);
        $input = ['feature' => 'chat_translate', 'revision' => 0, 'enabled' => '1', 'privacy_reviewed' => '1'];
        $response = $controller->policy($this->request('POST', '/platform/ai/policy', $input), app(TenantAiPolicy::class));
        $this->assertSame(302, $response->getStatusCode());
        $row = DB::connection('clubunio')->table('clubora.platform_ai_policies')->first();
        $this->assertSame(1, (int) $row->revision);
        try { $controller->policy($this->request('POST', '/platform/ai/policy', $input), app(TenantAiPolicy::class)); $this->fail('Stale policy accepted'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame(1, (int) DB::connection('clubunio')->table('clubora.platform_ai_policies')->value('revision'));
    }

    public function test_tariff_decimal_form_and_closed_month_reconciliation_create_exact_preview(): void
    {
        $this->assertSame('200', $this->inputValue($this->billing()->getContent(), 'markup_percent'));
        $response = $this->billing('POST', ['operation' => 'tariff', 'revision' => '0', 'effective_month' => '2026-11',
            'markup_percent' => '12.50', 'included_usd' => '0.100001', 'fx_chf_per_usd' => '0.900000',
            'fx_source' => 'Synthetic verified FX', 'reason' => 'Synthetic tariff request']);
        $this->assertSame(302, $response->getStatusCode());
        $tariff = DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->first();
        $this->assertNotNull($tariff);
        $this->assertSame(1250, (int) $tariff->markup_bps);
        $this->assertSame(100001, (int) $tariff->included_microusd);
        $this->assertSame(900000, (int) $tariff->fx_chf_per_usd_ppm);
        $this->assertSame('12.5', $this->inputValue($this->billing()->getContent(), 'markup_percent'));
        DB::connection('clubunio')->table('clubora.tenant_ai_usage')->insert(['id' => 'synthetic-usage', 'tenant_id' => 10, 'task' => 'assistant',
            'feature' => 'assistant', 'mode' => 'clubunio', 'project_id' => 'proj_synthetic', 'model' => 'synthetic', 'state' => 'completed',
            'reserved_microusd' => 1000000, 'actual_microusd' => 500000, 'search_calls' => 0, 'created_at' => '2026-11-10 12:00:00']);
        $response = $this->billing('POST', ['operation' => 'reconcile', 'usage_ids_text' => 'synthetic-usage',
            'usage_usd' => '1.000001', 'storage_usd' => '0.100000', 'provider_reference' => 'Synthetic invoice source',
            'evidence_sha256' => str_repeat('a', 64), 'storage_reviewed' => '1', 'provider_invoice_reviewed' => '1',
            'environment_allocation_reviewed' => '1', 'reason' => 'Synthetic invoice review']);
        $this->assertSame(302, $response->getStatusCode());
        $reconciliation = DB::connection('clubunio')->table('clubora.platform_ai_reconciliations')->first();
        $this->assertNotNull($reconciliation);
        $this->assertSame(1000001, (int) $reconciliation->usage_microusd);
        $this->billing('POST', ['operation' => 'preview', 'tariff_id' => $tariff->id, 'reconciliation_id' => $reconciliation->id,
            'reason' => 'Synthetic preview request']);
        $preview = DB::connection('clubunio')->table('clubora.platform_ai_billing_previews')->first();
        $this->assertNotNull($preview);
        $this->assertSame(101, (int) $preview->total_minor);
        config(['clubunio-ai-billing.erpnext_drafts_enabled'=>true,
            'clubunio-ai-billing.erpnext_company'=>'Synthetic Company', 'clubunio-ai-billing.erpnext_item_code'=>'AI-USAGE']);
        $html = $this->billing()->getContent();
        $this->assertStringContainsString('1.01', $html);
        $this->assertStringContainsString('name="expected_fingerprint"', $html);
        config(['clubunio-ai-billing.erpnext_drafts_enabled'=>false]);
        $blocked = $this->billing()->getContent();
        $this->assertStringNotContainsString('name="expected_fingerprint"', $blocked);
        $this->assertStringContainsString(trans('ai_platform.invoice_not_configured'), $blocked);
        Http::assertNothingSent();
    }

    public function test_cost_provider_form_encrypts_key_and_renders_masked_status_in_both_languages(): void
    {
        $this->providerFixture();
        $key = 'sk-admin-synthetic_workspace_cost_key';
        $response = $this->provider(['admin_key' => $key, 'enabled' => '1', 'revision' => '0']);
        $this->assertSame(302, $response->getStatusCode());
        $row = DB::connection('clubunio')->table('clubora.platform_openai_costs_connection')->first();
        $this->assertNotNull($row);
        $this->assertNotSame($key, $row->encrypted_key);
        $this->assertSame($key, Crypt::decryptString($row->encrypted_key));
        $this->assertSame(hash('sha256', $key), $row->key_hash);
        $this->assertSame(['ready' => true, 'enabled' => true, 'key_present' => true, 'revision' => 1],
            app(PlatformOpenAiCosts::class)->summary(Account::findOrFail(1)));
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $html = app(PlatformAiWorkspaceController::class)->index(
                $this->request('GET', '/platform/ai', ['month' => '2026-11']), app(TenantAiPolicy::class))->getContent();
            $this->assertStringContainsString(e(trans('ai_platform.provider_costs.key_present')).': '.e(trans('tenant_ai.yes')), $html);
            $this->assertStringNotContainsString($key, $html);
            $this->assertStringNotContainsString($row->encrypted_key, $html);
            $this->assertStringNotContainsString($row->key_hash, $html);
            $this->assertSame('', $this->inputValue($html, 'admin_key'));
        }
        $this->assertFalse(session()->has('_old_input'));
        $this->assertStringNotContainsString($key, json_encode(session()->all()));
        Http::assertNothingSent();
    }

    public function test_project_key_is_rejected_by_cost_provider_form_without_flashing_or_persisting_it(): void
    {
        $this->providerFixture();
        $key = 'sk-proj-synthetic_not_an_organization_admin_key';
        $response = $this->provider(['admin_key' => $key, 'enabled' => '1', 'revision' => '0']);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_openai_costs_connection')->count());
        $this->assertFalse(session()->has('_old_input'));
        $this->assertStringNotContainsString($key, json_encode(session()->all()));
        $this->assertSame(['ready' => true, 'enabled' => false, 'key_present' => false, 'revision' => 0],
            app(PlatformOpenAiCosts::class)->summary(Account::findOrFail(1)));
        Http::assertNothingSent();
    }

    public function test_disabling_cost_provider_with_blank_secret_keeps_encrypted_credential(): void
    {
        $this->providerFixture();
        $key = 'sk-admin-synthetic_workspace_cost_key';
        $this->provider(['admin_key' => $key, 'enabled' => '1', 'revision' => '0']);
        $table = DB::connection('clubunio')->table('clubora.platform_openai_costs_connection');
        $before = (clone $table)->first();
        $response = $this->provider(['admin_key' => '', 'revision' => '1']);
        $this->assertSame(302, $response->getStatusCode());
        $after = (clone $table)->first();
        $this->assertSame($before->encrypted_key, $after->encrypted_key);
        $this->assertSame($before->key_hash, $after->key_hash);
        $this->assertSame(2, (int) $after->revision);
        $this->assertSame(0, (int) $after->enabled);
        $this->assertSame($key, Crypt::decryptString($after->encrypted_key));
        $this->assertFalse(session()->has('_old_input'));
        Http::assertNothingSent();
    }

    public function test_non_platform_actor_cannot_save_global_cost_provider_credentials(): void
    {
        $this->providerFixture();
        try {
            $this->provider(['admin_key' => 'sk-admin-synthetic_workspace_cost_key', 'enabled' => '1', 'revision' => '0'], 2);
            $this->fail('Club administrator accepted as cost-provider operator');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_openai_costs_connection')->count());
        Http::assertNothingSent();
    }

    public function test_club_markup_override_is_versioned_and_does_not_replace_other_clubs_default(): void
    {
        $this->assertSame('200', $this->inputValue($this->billing()->getContent(), 'markup_percent'));
        foreach ([['month' => '2026-11', 'revision' => 0, 'markup_percent' => '12.50'],
            ['month' => '2026-12', 'revision' => 1, 'markup_percent' => '50.00']] as $version) {
            $response = $this->billing('POST', ['operation' => 'tariff', 'effective_month' => $version['month'],
                'included_usd' => '0', 'fx_chf_per_usd' => '0.900000', 'fx_source' => 'Synthetic verified FX',
                'reason' => 'Synthetic club-specific tariff', ...$version]);
            $this->assertSame(302, $response->getStatusCode());
        }
        $november = $this->billing()->getContent();
        $this->assertSame('12.5', $this->inputValue($november, 'markup_percent'));
        $this->assertSame('2', $this->inputValue($november, 'revision'));
        $this->assertSame('50', $this->inputValue($this->billing('GET', ['month' => '2026-12'])->getContent(), 'markup_percent'));
        $this->assertSame([1250, 5000], DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->orderBy('revision')->pluck('markup_bps')->map(fn ($v) => (int) $v)->all());
        DB::connection('clubunio')->table('clubora.tenants')->insert(['id' => 20, 'name' => 'Other Synthetic Club']);
        $other = app(PlatformAiBillingController::class)(
            $this->request('GET', '/platform/tenants/20/ai-billing', ['month' => '2026-12']), Tenant::findOrFail(20), app(PlatformAiBilling::class));
        $this->assertSame('200', $this->inputValue($other->getContent(), 'markup_percent'));
        $this->assertSame(20000, config('clubunio-ai-billing.default_markup_bps'));
        Http::assertNothingSent();
    }

    public function test_bad_decimal_and_open_month_do_not_persist_or_flash_inputs(): void
    {
        $this->billing('POST', ['operation' => 'tariff', 'revision' => '0', 'effective_month' => '2026-11', 'markup_percent' => '1e2',
            'included_usd' => '0', 'fx_chf_per_usd' => '0.9', 'fx_source' => 'Synthetic source', 'reason' => 'Synthetic tariff request']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->count());
        $this->assertFalse(session()->has('_old_input'));
        $this->billing('POST', ['operation' => 'reconcile', 'month' => '2026-12', 'usage_ids_text' => '', 'usage_usd' => '0', 'storage_usd' => '0',
            'provider_reference' => 'Synthetic private invoice', 'evidence_sha256' => str_repeat('a', 64),
            'storage_reviewed' => '1', 'provider_invoice_reviewed' => '1', 'environment_allocation_reviewed' => '1', 'reason' => 'Synthetic monthly review']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_ai_reconciliations')->count());
        $this->assertFalse(session()->has('_old_input'));
        Http::assertNothingSent();
    }
}
