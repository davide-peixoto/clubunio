<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{ChatGroupController, MobileEventEligibilityController, MobileMiddleware, MobileRepresentativesController, TeamMaterialController};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\{DB, Http, Mail};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ClubRequirementsRoutesTest extends TestCase
{
    private const ORIGIN = 'https://club-requirements.example.invalid';
    private const PREFIX = 'api/mobile/v1/clubs/{tenant}/';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => self::ORIGIN,
            'clubunio-domains.hosts' => [],
            'clubunio-domains.central_hosts' => ['club-requirements.example.invalid'],
            'clubunio-mobile.enabled' => true,
            'clubunio-chat-groups.enabled' => true,
            'clubunio-event-eligibility.enabled' => true,
            'clubunio-event-eligibility.tenant_ids' => [71],
            'clubunio-representatives.enabled' => true,
            'clubunio-representatives.tenant_ids' => [71],
            'clubunio-team-material.enabled' => true,
            'clubunio-team-material.tenant_ids' => [71],
            'cache.default' => 'array',
            'session.driver' => 'array',
            'database.default' => 'club-requirements-routes-no-database',
            'database.connections' => [],
        ]);
        Http::preventStrayRequests();
        Mail::fake();
        // These are registry/auth-boundary tests, not module fixtures or domain tests.
        DB::shouldReceive('connection')->never();
    }

    public static function contracts(): array
    {
        return [
            'group options' => ['GET', 'chat-groups', ChatGroupController::class, 'options', 'clubunio.mobile.chat-groups.options'],
            'group contacts' => ['GET', 'chat-groups/contacts', ChatGroupController::class, 'contacts', 'clubunio.mobile.chat-groups.contacts'],
            'group create' => ['POST', 'chat-groups', ChatGroupController::class, 'create', 'clubunio.mobile.chat-groups.create'],
            'group settings read' => ['GET', 'chat-groups/system-settings', ChatGroupController::class, 'systemSettings', 'clubunio.mobile.chat-groups.system-settings'],
            'group settings update' => ['POST', 'chat-groups/system-settings', ChatGroupController::class, 'systemSettings', 'clubunio.mobile.chat-groups.system-settings'],
            'group show' => ['GET', 'chat-groups/{chat}', ChatGroupController::class, 'show', 'clubunio.mobile.chat-groups.show'],
            'group image' => ['GET', 'chat-groups/{chat}/image', ChatGroupController::class, 'image', 'clubunio.mobile.chat-groups.image'],
            'group command' => ['POST', 'chat-groups/{chat}/{action}', ChatGroupController::class, 'command', 'clubunio.mobile.chat-groups.command'],
            'event registration' => ['POST', 'events/{event}/registrations', MobileEventEligibilityController::class, 'register', 'clubunio.mobile.event-eligibility.register'],
            'representatives index' => ['GET', 'members/{member}/representatives', MobileRepresentativesController::class, 'index', 'clubunio.mobile.representatives.index'],
            'representative billing selection' => ['PATCH', 'members/{member}/billing-recipient', MobileRepresentativesController::class, 'billing', 'clubunio.mobile.representatives.billing'],
            'representatives create' => ['POST', 'members/{member}/representatives', MobileRepresentativesController::class, 'save', 'clubunio.mobile.representatives.create'],
            'representatives update' => ['PATCH', 'members/{member}/representatives/{representative}', MobileRepresentativesController::class, 'save', 'clubunio.mobile.representatives.update'],
            'material index' => ['GET', 'teams/{team}/materials', TeamMaterialController::class, 'index', 'clubunio.mobile.team-material.index'],
            'material create' => ['POST', 'teams/{team}/materials', TeamMaterialController::class, 'save', 'clubunio.mobile.team-material.create'],
            'material preview' => ['GET', 'teams/{team}/materials/carryover-preview', TeamMaterialController::class, 'preview', 'clubunio.mobile.team-material.preview'],
            'material carryover' => ['POST', 'teams/{team}/materials/carryover', TeamMaterialController::class, 'carryover', 'clubunio.mobile.team-material.carryover'],
            'material update' => ['PATCH', 'teams/{team}/materials/{material}', TeamMaterialController::class, 'save', 'clubunio.mobile.team-material.update'],
            'material action' => ['POST', 'teams/{team}/materials/{material}/{operation}', TeamMaterialController::class, 'action', 'clubunio.mobile.team-material.action'],
        ];
    }

    private static function path(string $suffix, array $parameters = []): string
    {
        $values = array_replace(['tenant' => '71', 'chat' => '31', 'action' => 'update', 'event' => '41',
            'member' => '11', 'representative' => '51', 'team' => '21', 'material' => '61', 'operation' => 'issue'], $parameters);
        $replace = [];
        foreach ($values as $key => $value) $replace['{'.$key.'}'] = $value;
        return '/'.strtr(self::PREFIX.$suffix, $replace);
    }

    #[DataProvider('contracts')]
    public function test_booted_registry_has_each_contract_once_with_real_auth_and_tenant_middleware(
        string $method, string $suffix, string $controller, string $action, ?string $name,
    ): void {
        // Use the application's booted registry; never register isolated copies here.
        $routes = app('router')->getRoutes();
        $registered = collect($routes->getRoutes())->filter(fn (Route $route) => $route->uri() === self::PREFIX.$suffix
            && in_array($method, $route->methods(), true));
        $this->assertCount(1, $registered, $method.' '.self::PREFIX.$suffix);
        $route = $routes->match(Request::create(self::ORIGIN.self::path($suffix), $method));
        $this->assertSame($registered->first(), $route);
        $this->assertSame($controller.'@'.$action, $route->getActionName());
        $this->assertTrue(method_exists($controller, $action));
        $expectedMethods = $suffix === 'chat-groups/system-settings' ? ['GET', 'POST', 'HEAD']
            : ($method === 'GET' ? ['GET', 'HEAD'] : [$method]);
        $this->assertSame($expectedMethods, $route->methods());
        $this->assertContains('tenant', $route->parameterNames());
        $this->assertSame('71', $route->parameter('tenant'));
        $this->assertContains('api', $route->gatherMiddleware());
        $this->assertContains(MobileMiddleware::class, app('router')->gatherRouteMiddleware($route));
        $this->assertNotContains(MobileMiddleware::class, $route->excludedMiddleware());
        if ($name !== null) {
            $this->assertSame($name, $route->getName());
            $this->assertSame($route, $routes->getByName($name));
        }
    }

    public function test_package_route_names_are_unique_in_the_entire_booted_registry(): void
    {
        $controllers = [ChatGroupController::class, MobileEventEligibilityController::class,
            MobileRepresentativesController::class, TeamMaterialController::class];
        $all = collect(app('router')->getRoutes()->getRoutes());
        $package = $all->filter(fn (Route $route) => in_array($route->getControllerClass(), $controllers, true));
        $logicalRoutes = array_unique(array_map(fn ($contract) => $contract[1].'@'.$contract[3], self::contracts()));
        $this->assertGreaterThanOrEqual(count($logicalRoutes), $package->count());
        $collisions = [];
        foreach ($package->map(fn (Route $route) => $route->getName())->filter()->unique() as $name) {
            $matches = $all->filter(fn (Route $route) => $route->getName() === $name);
            if ($matches->count() > 1) {
                $collisions[$name] = ['registry_count' => $matches->count(), 'package_routes' => $matches
                    ->filter(fn (Route $route) => in_array($route->getControllerClass(), $controllers, true))
                    ->map(fn (Route $route) => implode('|', $route->methods()).' '.$route->uri())->values()->all()];
            }
        }
        $this->assertSame([], $collisions, 'Duplicate package route names; assign explicit names in the integration routes.');
    }

    #[DataProvider('contracts')]
    public function test_public_requests_without_personal_token_stop_before_any_database_or_module_access(
        string $method, string $suffix, string $controller, string $action, ?string $name,
    ): void {
        foreach (['', 'Bearer integration-token-is-not-a-personal-session'] as $authorization) {
            $response = $this->json($method, self::ORIGIN.self::path($suffix), [], ['Authorization' => $authorization]);
            $response->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated')->assertJsonMissingPath('data')
                ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Request-ID');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }
    }

    #[DataProvider('contracts')]
    public function test_no_tenantless_or_non_numeric_tenant_alias_can_reach_package_controllers(
        string $method, string $suffix, string $controller, string $action, ?string $name,
    ): void {
        $tenantless = str_replace('/clubs/71/', '/', self::path($suffix));
        foreach ([$tenantless, self::path($suffix, ['tenant' => 'not-a-tenant'])] as $path) {
            foreach (['', 'Bearer 00000000-0000-4000-8000-000000000001.'.str_repeat('a', 64)] as $authorization) {
                $this->json($method, self::ORIGIN.$path, [], ['Authorization' => $authorization])
                    ->assertNotFound()->assertJsonMissingPath('data');
            }
        }
    }

    public function test_object_ids_and_command_allowlists_are_enforced_by_actual_route_matching(): void
    {
        foreach (self::contracts() as [$method, $suffix]) {
            foreach (['chat', 'event', 'member', 'representative', 'team', 'material'] as $parameter) {
                if (! str_contains($suffix, '{'.$parameter.'}')) continue;
                $this->json($method, self::ORIGIN.self::path($suffix, [$parameter => 'not-an-id']))->assertNotFound();
            }
        }
        foreach (['update', 'add', 'remove', 'moderator', 'leave', 'archive'] as $action) {
            $route = app('router')->getRoutes()->match(Request::create(self::ORIGIN.self::path('chat-groups/{chat}/{action}', ['action' => $action]), 'POST'));
            $this->assertSame(ChatGroupController::class.'@command', $route->getActionName());
        }
        foreach (['issue', 'return', 'loss', 'damage', 'replacement'] as $operation) {
            $route = app('router')->getRoutes()->match(Request::create(self::ORIGIN.self::path('teams/{team}/materials/{material}/{operation}', ['operation' => $operation]), 'POST'));
            $this->assertSame(TeamMaterialController::class.'@action', $route->getActionName());
        }
        foreach (['delete', 'publish', 'unknown'] as $command) {
            $this->postJson(self::ORIGIN.self::path('chat-groups/{chat}/{action}', ['action' => $command]))->assertNotFound();
            $this->postJson(self::ORIGIN.self::path('teams/{team}/materials/{material}/{operation}', ['operation' => $command]))->assertNotFound();
        }
    }
}
