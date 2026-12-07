<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\Accounting\AccountingFrameworkGate;
use App\ClubUnio\Integrations\InvoicePaymentService;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\PaymentSimulationAttempts;
use App\ClubUnio\Integrations\Payments\RaiseNowDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\SaferpayDevelopmentSimulation;
use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class IntegrationProductionGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://app.clubunio.com', 'clubunio-integration-platform.enabled' => true,
            'clubunio-integration-platform.development' => false, 'clubunio-accounting-framework.enabled' => true,
            'clubunio-payment-sandbox.enabled' => false,
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->statement("ATTACH DATABASE ':memory:' AS clubora");
        Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_production_platform_and_accounting_optin_do_not_enable_simulation_entrypoints(): void
    {
        $connections = app(IntegrationConnections::class);
        $this->assertTrue($connections->available());
        $this->assertTrue(app(AccountingFrameworkGate::class)->enabled());
        $this->assertFalse($connections->simulationsAvailable());
        $actor = new Account;
        $scope = ['tenant_id' => 10, 'connection_id' => 2, 'mode' => 'simulation'];
        foreach ([fn () => $connections->save($actor, 10, []),
            fn () => app(InvoicePaymentService::class)->simulate(new Invoice),
            fn () => app(RaiseNowDevelopmentSimulation::class)->run($actor, 10, 'pending'),
            fn () => app(SaferpayDevelopmentSimulation::class)->run($actor, 10, 'pending'),
            fn () => app(PaymentEventsDevelopmentSimulation::class)->run($actor, 10, 'stripe', 'paid'),
            fn () => app(PaymentEventsDevelopmentSimulation::class)->replay($actor, 10, 1, 'synthetic reason'),
            fn () => app(PaymentIdentityStore::class)->bindAccount($scope, 'acct_fixture'),
            fn () => app(PaymentSimulationAttempts::class)->record(new IntegrationConnection, new Invoice, [])] as $action) {
            try { $action(); $this->fail('Accounting enabled a payment simulation'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\LogicException) { $this->assertTrue(true); }
        }
        $this->assertFalse(app(PaymentRouting::class)->resolve(10, 'general_invoice')['allowed']);
        $this->assertFalse(app(InvoicePaymentService::class)->metadata(new Invoice)['available']);
        Http::assertNothingSent();
    }

    public function test_development_flag_cannot_unlock_simulations_on_production_host(): void
    {
        config(['clubunio-integration-platform.development' => true]);
        foreach (['https://app.clubunio.com', 'https://dev.clubunio.ch.evil.test', 'https://user@dev.clubunio.ch', 'https://stage.clubunio.com:443', 'https://stage.clubunio.com/path'] as $url) {
            config(['app.url' => $url]);
            $this->assertFalse(app(IntegrationConnections::class)->simulationsAvailable(), $url);
        }
        foreach (['https://dev.clubunio.ch', 'https://stage.clubunio.com'] as $url) {
            config(['app.url' => $url]);
            $this->assertTrue(app(IntegrationConnections::class)->simulationsAvailable());
        }
    }

    public function test_accounting_mode_cannot_enter_payment_identity_scope(): void
    {
        $this->expectExceptionMessage('invalid_payment_scope');
        app(PaymentIdentityStore::class)->bindAccount(['tenant_id' => 10, 'connection_id' => 2, 'mode' => 'accounting'], 'company');
    }
}
