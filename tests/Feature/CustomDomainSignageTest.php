<?php

namespace Tests\Feature;

use App\ClubUnio\Http\PublicWebController;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PublicWebService, TenantDomainService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomDomainSignageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://app.example.test', 'clubunio-domains.hosts' => [],
            'clubunio-domains.central_hosts' => ['app.example.test'], 'cache.default' => 'array',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.tenants(id integer PRIMARY KEY,slug text,name text);
            CREATE TABLE clubora.tenant_domains(tenant_id integer,host text,active boolean,ownership_verified boolean,dns_verified boolean,tls_verified boolean);
            INSERT INTO clubora.tenants VALUES(1,'synthetic-club','Synthetic Club');");
    }

    public function test_alias_is_unavailable_on_central_host(): void
    {
        $request = Request::create('https://app.example.test/signage');
        $this->app->instance('request', $request);
        $this->assertNull(app(TenantDomainService::class)->resolve($request));
        $this->expectException(HttpException::class);
        (new PublicWebController)->domainSignage($request);
    }

    public function test_alias_uses_only_verified_bound_tenant_and_retains_public_access_gate(): void
    {
        $row = ['tenant_id' => 1, 'host' => 'club.example.test', 'active' => true,
            'ownership_verified' => true, 'dns_verified' => true, 'tls_verified' => true];
        $table = DB::connection('clubunio')->table('clubora.tenant_domains');
        foreach (['active', 'ownership_verified', 'dns_verified', 'tls_verified'] as $flag) {
            $table->delete(); $table->insert(array_replace($row, [$flag => false]));
            try { app(TenantDomainService::class)->resolve(Request::create('https://club.example.test/signage')); $this->fail($flag); }
            catch (HttpException $error) { $this->assertSame(404, $error->getStatusCode()); }
        }
        $table->delete(); $table->insert($row);
        $request = Request::create('https://club.example.test/signage?tenant=other');
        $tenant = app(TenantDomainService::class)->resolve($request);
        $this->assertSame(1, (int) $tenant->id);
        $request->attributes->set(TenantDomainService::class, $tenant);
        $this->app->instance('request', $request);
        $this->mock(PublicWebService::class)->shouldReceive('authorize')->once()
            ->withArgs(fn ($bound, $surface) => $bound->is($tenant) && $surface === 'signage')
            ->andReturnUsing(fn () => abort(404));
        $this->expectException(HttpException::class);
        (new PublicWebController)->domainSignage($request);
    }
}
