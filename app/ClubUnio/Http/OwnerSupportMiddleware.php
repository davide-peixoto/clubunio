<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\OwnerSupport;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class OwnerSupportMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has(OwnerSupport::KEY)
            || $request->routeIs('clubunio.platform.owner-support.stop')) return $next($request);

        $service = app(OwnerSupport::class);
        $row = $service->resolve($request);
        if ($request->routeIs('clubunio.verein.oidc.*', 'clubunio.platform.oidc.*')) return $next($request);
        if ($request->routeIs('filament.clubunio.auth.logout', 'clubunio.portal.logout', 'clubunio.platform.logout')) {
            $service->stop($request, 'logout');
            return $next($request);
        }
        // The platform always keeps the original owner identity while inspecting a user.
        if ($row->target_id && $request->routeIs('clubunio.platform.*')) return $next($request);
        if ($row->target_id && $row->auth_guard === 'clubunio') {
            return app(RequireStrongWebSession::class)->handle($request, fn ($request) => $this->during($request, $next, $row));
        }
        return $this->during($request, $next, $row);
    }

    private function during(Request $request, Closure $next, object $row): Response
    {
        $service = app(OwnerSupport::class);
        $tenant = Tenant::findOrFail($row->tenant_id);
        $routeTenant = $request->route('tenant');
        $sameTenant = ! $routeTenant || ($routeTenant instanceof Tenant ? $routeTenant->is($tenant)
            : in_array((string) $routeTenant, [(string) $tenant->id, $tenant->slug], true));
        abort_unless($sameTenant, 403, trans('owner_support.wrong_tenant'));
        // Owner support is a web capability; API/mobile authentication stays independent.
        abort_if($request->is('api/*', 'account/security/*', 'support/impersonation*'), 403);
        if ($row->target_id && ! app(ImpersonationMiddleware::class)->safeRoute($request)) {
            $service->audit($row->actor_id, $row->tenant_id, $row->id, 'blocked',
                ['route' => $request->route()?->getName(), 'method' => $request->method(), 'target_id' => $row->target_id]);
            abort(403, trans('owner_support.read_only'));
        }
        $request->attributes->set(OwnerSupport::CONTEXT, $row);
        $original = Auth::guard('clubunio')->user();
        $actor = $request->user($row->auth_guard)->fresh();
        if ($request->isMethod('GET') && ! $row->target_id && $service->allows($actor, $tenant)) {
            $request->attributes->set(OwnerSupport::READ_SNAPSHOT, ['context' => $row, 'tenant' => $tenant]);
        }
        $target = $row->target_id ? \App\ClubUnio\Models\Account::findOrFail($row->target_id) : null;
        $originalPortal = Auth::guard('portal')->user();
        if ($target) {
            $request->attributes->set('clubunio_impersonation', $row);
            Auth::guard('portal')->setUser($target);
        }
        $passwordHashKey = 'password_hash_clubunio';
        $previousPasswordHash = $request->session()->get($passwordHashKey);
        $hadPasswordHash = $request->session()->has($passwordHashKey);
        // AuthenticateSession must validate this request's already verified platform
        // actor, while preserving an independently signed-in club user's hash.
        if ($row->auth_guard === 'platform' || $target) $request->session()->put($passwordHashKey, ($target ?? $actor)->getAuthPassword());
        Auth::guard('clubunio')->setUser($target ?? $actor);
        try {
            $service->audit($row->actor_id, $row->tenant_id, $row->id, 'request',
                ['route' => $request->route()?->getName(), 'method' => $request->method(), 'target_id' => $row->target_id]);
            $response = $next($request);
            $service->audit($row->actor_id, $row->tenant_id, $row->id, 'response',
                ['route' => $request->route()?->getName(), 'method' => $request->method(), 'status' => $response->getStatusCode()]);
            if (str_contains((string) $response->headers->get('Content-Type'), 'text/html') && ! $response->isRedirection()) {
                $banner = view('clubunio.support.owner-banner', compact('tenant', 'actor', 'target'))->render();
                $html = $response->getContent();
                $response->setContent(preg_match('/<body\b[^>]*>/i', $html)
                    ? preg_replace_callback('/<body\b[^>]*>/i', fn ($m) => $m[0].$banner, $html, 1) : $banner.$html);
            }
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-ClubUnio-Support', 'owner');
            return $response;
        } catch (\Throwable $error) {
            $service->audit($row->actor_id, $row->tenant_id, $row->id, 'failed',
                ['route' => $request->route()?->getName(), 'method' => $request->method()]);
            throw $error;
        } finally {
            $original ? Auth::guard('clubunio')->setUser($original) : Auth::guard('clubunio')->forgetUser();
            if ($row->auth_guard === 'platform' || $target) {
                $hadPasswordHash ? $request->session()->put($passwordHashKey, $previousPasswordHash)
                    : $request->session()->forget($passwordHashKey);
            }
            if ($target) {
                $originalPortal ? Auth::guard('portal')->setUser($originalPortal) : Auth::guard('portal')->forgetUser();
                $request->attributes->remove('clubunio_impersonation');
            }
            $request->attributes->remove(OwnerSupport::CONTEXT);
            $request->attributes->remove(OwnerSupport::READ_SNAPSHOT);
        }
    }
}
