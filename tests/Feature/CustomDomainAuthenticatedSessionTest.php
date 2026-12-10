<?php

namespace Tests\Feature;

use App\ClubUnio\Http\RequireStrongWebSession;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AccountSecurity, VereinOidcDomain};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomDomainAuthenticatedSessionTest extends TestCase
{
    public static function origins(): array
    {
        return [
            'central' => ['https://central.test', 'https://central.test', true, true],
            'verified club' => ['https://club.test', 'https://club.test', true, true],
            'wrong tenant' => ['https://club.test', 'https://club.test', false, false],
            'cross-origin proof' => ['https://club.test', 'https://central.test', true, false],
            'unknown host' => ['https://other.test', 'https://other.test', true, false],
            'insecure request' => ['http://club.test', 'http://club.test', true, false],
        ];
    }

    #[DataProvider('origins')]
    public function test_authenticated_request_enforces_its_origin_and_tenant(string $origin, string $proofOrigin, bool $allowed, bool $accepted): void
    {
        config(['clubunio-verein-oidc.enabled' => true, 'clubunio-verein-oidc.only' => false,
            'clubunio-verein-oidc.origin' => 'https://central.test', 'clubunio-verein-oidc.subjects' => [1],
            'clubunio-verein-oidc.web_mfa_acr' => 'synthetic-mfa', 'clubunio-platform-oidc.enabled' => false,
            'clubunio-web-sso.enabled' => false, 'clubunio-role-mfa.enabled' => false]);
        $actor = new class extends Account {
            public bool $allowed = true;
            public function canAccessTenant(Model $tenant): bool { return $this->allowed; }
        };
        $actor->forceFill(['id' => 1, 'active' => true, 'api_only' => false]);$actor->allowed = $allowed;
        $this->app->instance(AccountSecurity::class, new class {
            public function stamp($actor): string { return 'copy-proof-stamp'; }
            public function requiresStrongLogin($actor): bool { return true; }
        });
        $this->app->instance(VereinOidcDomain::class, new class {
            public function configuration(Request $request): ?array {
                return $request->isSecure() && $request->getHost() === 'club.test'
                    ? ['origin' => 'https://club.test', 'tenant' => new Tenant(['id' => 12])] : null;
            }
        });
        $guard = new class($actor) {
            public int $logouts = 0;
            public function __construct(public ?Account $actor) {}
            public function user() { return $this->actor; }
            public function logout() { $this->logouts++;$this->actor = null; }
        };
        Auth::shouldReceive('guard')->with('clubunio')->andReturn($guard);
        Auth::shouldReceive('guard')->with('portal')->andReturn(new class { public function user() { return null; } });
        $request = Request::create($origin.'/');
        $request->setRouteResolver(fn () => (new Route('GET', '/', fn () => null))->name('filament.clubunio.pages.dashboard'));
        $session = new Store('origin-test', new ArraySessionHandler(30));$session->start();$request->setLaravelSession($session);
        $request->session()->put(['clubunio.oidc.account' => 1, 'clubunio.oidc.expires' => time()+300,
            'clubunio.oidc.origin' => $proofOrigin, 'clubunio.oidc.assurance' => ['id' => 1, 'level' => 'synthetic-mfa',
                'auth_time' => time(), 'issued_at' => time(), 'stamp' => 'copy-proof-stamp']]);
        $response = app(RequireStrongWebSession::class)->handle($request, fn () => response('authenticated-dashboard', 200));
        $this->assertSame($accepted ? 200 : 302, $response->getStatusCode());
        $this->assertSame($accepted ? 0 : 1, $guard->logouts);
        if ($accepted) $this->assertSame('authenticated-dashboard', $response->getContent());
    }
}
