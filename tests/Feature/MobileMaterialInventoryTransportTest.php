<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MobileMaterialInventoryController, MobileMiddleware};
use App\ClubUnio\Services\TenantDomainService;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MobileMaterialInventoryTransportTest extends TestCase
{
    public function test_every_inventory_route_uses_the_personal_mobile_session_boundary(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), '/material-inventory'));
        $this->assertCount(22, $routes);
        foreach ($routes as $route) {
            $this->assertContains(MobileMiddleware::class, $route->gatherMiddleware());
            $this->assertStringContainsString(MobileMaterialInventoryController::class, $route->getActionName());
            $this->assertStringContainsString('clubs/{tenant}', $route->uri());
        }
        $this->assertSame('[0-9]+', Route::getRoutes()->getByName('clubunio.mobile.material-inventory.articles.update')->wheres['record']);
    }

    public function test_anonymous_access_is_rejected_before_any_inventory_read_or_write(): void
    {
        config(['clubunio-mobile.enabled' => true]);
        $this->mock(TenantDomainService::class)->shouldReceive('resolve')->andReturnNull();
        $this->getJson('/api/mobile/v1/clubs/71/material-inventory')->assertUnauthorized();
        $this->postJson('/api/mobile/v1/clubs/71/material-inventory/transfer', ['quantity' => 1])->assertUnauthorized();
    }
}
