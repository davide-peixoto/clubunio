<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\AccountingAdapterRegistry;
use App\ClubUnio\Integrations\Accounting\BexioAccountingAdapter;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioInvoiceTransferService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class IntegrationAccountingAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora; CREATE TABLE clubora.tenants(id integer primary key,accounting_provider text); INSERT INTO clubora.tenants VALUES(10,'bexio'),(20,'erpnext'),(30,'none');");
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_both_adapters_delegate_to_existing_guarded_services_without_new_write_path(): void
    {
        foreach ([10 => BexioInvoiceTransferService::class, 20 => ErpNextInvoiceTransferService::class] as $id => $class) {
            $actor = new Account;
            $tenant = Tenant::findOrFail($id);
            $result = (object) ['state' => 'pending'];
            $this->mock($class)->shouldReceive('transfer')->once()->with($actor, \Mockery::on(fn ($t) => $t->id === $id), 7, 3)->andReturn($result);
            $this->assertSame($result, app(AccountingAdapterRegistry::class)->forTenant($tenant)->transferDraft($actor, $tenant, 7, 3));
        }
        Http::assertNothingSent();
    }

    public function test_provider_mismatch_fails_before_calling_legacy_transport(): void
    {
        $this->mock(BexioInvoiceTransferService::class)->shouldNotReceive('transfer');
        try {
            app(BexioAccountingAdapter::class)->transferDraft(new Account, Tenant::findOrFail(20), 7, 3);
            $this->fail('Wrong provider accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_no_provider_fails_closed(): void
    {
        try {
            app(AccountingAdapterRegistry::class)->forTenant(Tenant::findOrFail(30));
            $this->fail('No provider accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_registry_enforces_opted_in_accounting_binding_before_resolving_adapter(): void
    {
        config(['clubunio-integration-platform.enabled' => true, 'clubunio-accounting-framework.enabled' => true]);
        $this->app->instance(\App\ClubUnio\Integrations\Accounting\AccountingConnections::class, new class {
            public function assertBound(Tenant $tenant, string $provider): void { abort(409, 'missing_accounting_binding'); }
        });
        $this->mock(BexioInvoiceTransferService::class)->shouldNotReceive('transfer');
        $this->expectExceptionMessage('missing_accounting_binding');
        app(AccountingAdapterRegistry::class)->forTenant(Tenant::findOrFail(10));
    }
}
