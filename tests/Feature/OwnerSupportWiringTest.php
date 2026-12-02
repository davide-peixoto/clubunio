<?php

namespace Tests\Feature;

use App\ClubUnio\Http\{OwnerSupportMiddleware, RequireStrongWebSession};
use Illuminate\Http\Request;
use Tests\TestCase;

class OwnerSupportWiringTest extends TestCase
{
    public function test_support_context_is_resolved_before_club_authentication_on_panel_and_bexio(): void
    {
        $router = app('router');
        foreach (['/', '/integrations/bexio'] as $path) {
            $route = $router->getRoutes()->match(Request::create('https://app.clubunio.com'.$path));
            $middleware = $router->gatherRouteMiddleware($route);
            $support = array_search(OwnerSupportMiddleware::class, $middleware, true);
            $strong = array_search(RequireStrongWebSession::class, $middleware, true);
            $this->assertNotFalse($support, $path);
            $this->assertNotFalse($strong, $path);
            $this->assertLessThan($strong, $support, $path);
        }
    }
}
