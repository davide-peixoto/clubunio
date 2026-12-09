<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Api\ApiErrors;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\TenantDomainService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class MobileMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('mobile.processing_started', hrtime(true));
        $request->attributes->set('clubunio.api.request_id', (string) Str::uuid());
        try {
            $logout = $request->isMethod('DELETE')
                && $request->routeIs('clubunio.mobile.logout', 'clubunio.mobile.revoke');
            abort_unless(config('clubunio-mobile.enabled') || $logout, 503);
            $bound = app(TenantDomainService::class)->resolve($request);
            if ($request->routeIs('clubunio.mobile.login', 'clubunio.mobile.security-pair')) {
                return $this->protect($next($request));
            }
            $actor = app(MobileSessions::class)->authenticate($request);
            $request->attributes->set('mobile.actor', $actor);
            return app(MobileReadContext::class)->during($request, $actor, function () use ($request, $next, $actor, $bound) {
                $key = 'mobile-rate:'.$actor->id;
                abort_if(RateLimiter::tooManyAttempts($key, 240), 429);
                RateLimiter::hit($key, 60);
                if ($request->route('tenant')) {
                    $tenant = Tenant::whereKey($request->route('tenant'))->firstOrFail();
                    abort_if($bound && ! $bound->is($tenant), 404);
                    app(MobileAccess::class)->enter($actor, $tenant);
                    app(MobileBootstrapState::class)->authorizeTenant($request, $tenant);
                    $request->attributes->set('mobile.tenant', $tenant);
                    $request->attributes->set('mobile.season_scope', true);
                    $releases=app(\App\ClubUnio\Services\MobileModuleReleases::class);
                    if ($releases->enabled()) {
                        $path=preg_replace('~^.*?/clubs/[1-9][0-9]*/~','',$request->path());
                        $first=explode('/',$path)[0];
                        $module=match($first) {
                            'chats','chat-groups','messages','polls','direct','contacts','attachments','chat-preferences','blocks','reports'=>'Chat',
                            'planning','events'=>'Teamplanung', 'my-teams','teams'=>'Teams','expenses'=>'Spesen',
                            'members','invoices'=>'Mitglieder','documents','member-documents'=>'Dokumente','bus'=>'BusReservationen',
                            'facilities','pitch-planning'=>'Platzverfugbarkeit','registrations'=>'MitgliederAnmeldungen',
                            'training','training-plans'=>'Trainingsplaner','sponsor-run'=>'Sponsorenlauf','penalty'=>'Penalty','clubhouse'=>'Clubhaus',
                            'material-inventory'=>'Material',default=>null,
                        };
                        if (str_ends_with($path,'/chat') || $path==='announcements/preview') $module='Chat';
                        $section=$first==='facilities'?'Anlagenstatus':(($first==='pitch-planning'||str_ends_with($path,'/pitch-calendar'))?'Platzreservationen':null);
                        if ($section!==null) {
                            abort_unless($releases->allows($actor,$tenant,$section),403);
                            abort_unless(in_array('Platzverfugbarkeit',app(\App\ClubUnio\Services\MobileModuleSettings::class)->visibleKeys($actor,$tenant),true),403);
                        }
                        if ($module!==null) abort_unless(in_array($module,app(\App\ClubUnio\Services\MobileModuleSettings::class)->visibleKeys($actor,$tenant),true),403);
                    }
                }

                return $this->protect($next($request));
            });
        } catch (\Throwable $e) {
            return $this->protect(app(ApiErrors::class)->render($e, $request));
        }
    }

    private function protect($response)
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $started = request()->attributes->get('mobile.processing_started');
        if (is_int($started)) {
            $response->headers->set('Server-Timing', 'app;dur='.number_format(min(120000, max(0, (hrtime(true)-$started)/1e6)), 2, '.', ''));
        }
        $response->headers->set('X-Request-ID', request()->attributes->get('clubunio.api.request_id'));

        return $response;
    }
}
