<?php

namespace Tests\Feature;

use App\ClubUnio\Http\{PlatformAiBillingController, PlatformAiWorkspaceController};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{PlatformAiBilling, TenantAiPolicy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Route};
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
        $response = $this->billing('POST', ['operation' => 'tariff', 'revision' => '0', 'effective_month' => '2026-11',
            'markup_percent' => '12.50', 'included_usd' => '0.100001', 'fx_chf_per_usd' => '0.900000',
            'fx_source' => 'Synthetic verified FX', 'reason' => 'Synthetic tariff request']);
        $this->assertSame(302, $response->getStatusCode());
        $tariff = DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->first();
        $this->assertNotNull($tariff);
        $this->assertSame(1250, (int) $tariff->markup_bps);
        $this->assertSame(100001, (int) $tariff->included_microusd);
        $this->assertSame(900000, (int) $tariff->fx_chf_per_usd_ppm);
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
        $html = $this->billing()->getContent();
        $this->assertStringContainsString('1.01', $html);
        $this->assertStringContainsString('name="expected_fingerprint"', $html);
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
