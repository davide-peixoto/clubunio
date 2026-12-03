<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\MemberStatus;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\EmergencyPasswordLogin;
use App\ClubUnio\Services\MemberAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PortalController
{
    public function loginForm(Request $request)
    {
        $emergency = config('clubunio-verein-oidc.only');
        if ($emergency && !$request->boolean('emergency')) {
            return redirect()->route('clubunio.verein.oidc.start');
        }
        abort_if($emergency && !app(EmergencyPasswordLogin::class)->expires($request), 404);

        return response()->view('clubunio.portal.login', compact('emergency'))->header('Cache-Control', 'private, no-store');
    }

    public function login(Request $request, MemberAccessService $access)
    {
        $data = $request->validate(['username' => 'required|string|max:255', 'password' => 'required|string|max:4096']);
        $username = mb_strtolower(trim($data['username']));
        $keys = ['portal-login:'.hash('sha256', $request->ip().'|'.$username) => 5,
            'portal-login-ip:'.hash('sha256', $request->ip()) => 30];
        foreach ($keys as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw ValidationException::withMessages(['username' => __('Zu viele Versuche. Bitte in einer Minute erneut versuchen.')]);
            }
            RateLimiter::hit($key, 60);
        }
        $guard = Auth::guard('portal');
        if (config('clubunio-verein-oidc.only')) {
            $emergency = app(EmergencyPasswordLogin::class);
            abort_unless($request->boolean('emergency') && $emergency->expires($request), 404);
            [$actor, $stamp] = $emergency->authenticate($request, $username, $data['password']);
            $tenant = $actor->tenants()->get()->first(fn ($tenant) => $access->canEnter($actor, $tenant));
            abort_unless($tenant, 401);
            $emergency->record($actor, 'portal');
            $guard->login($actor);
            $request->session()->regenerate();
            $request->session()->put('clubunio.emergency.portal', $stamp);
            RateLimiter::clear(array_key_first($keys));

            return redirect()->route('clubunio.portal.members', ['tenant' => $tenant->slug]);
        }
        if ($guard->attempt(['username' => $username, 'password' => $data['password'], 'active' => true, 'api_only' => false])) {
            $actor = $guard->user();
            $security = app(\App\ClubUnio\Services\AccountSecurity::class);
            if ($security->requiresStrongLogin($actor)) {
                $guard->logout();
                $request->session()->regenerate();
                abort_unless(config('clubunio-verein-oidc.enabled'), 403);
                return redirect()->route('clubunio.verein.oidc.start');
            }
            $tenants = $actor->tenants()->get()->filter(fn ($tenant) => $access->canEnter($actor, $tenant));
            if ($tenants->isNotEmpty()) {
                $request->session()->regenerate();
                RateLimiter::clear(array_key_first($keys));

                return redirect()->route('clubunio.portal.members', ['tenant' => $tenants->first()->slug]);
            }
            $guard->logout();
        }
        throw ValidationException::withMessages(['username' => __('Anmeldung nicht möglich. Zugangsdaten oder Mitgliedsfreigabe prüfen.')]);
    }

    public function members(Request $request, Tenant $tenant, MemberAccessService $access)
    {
        $actor = $request->user('portal');
        abort_unless($access->canEnter($actor, $tenant), 403);
        $data = $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|integer']);
        $q = trim($data['q'] ?? '');
        $query = $access->visibleMembers($actor, $tenant, 'view');
        $members = $query->select(['clubora.members.id', 'first_name', 'last_name', 'company', 'city', 'email', 'mobile', 'status_id'])
            ->with('status:id,name')->when($q !== '', fn ($query) => $query->where(fn ($query) => $query->where('first_name', 'ilike', '%'.$q.'%')
            ->orWhere('last_name', 'ilike', '%'.$q.'%')->orWhere('company', 'ilike', '%'.$q.'%')))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status_id', $status))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25)->withQueryString();
        $tenants = $actor->tenants()->get()->filter(fn ($t) => $access->canEnter($actor, $t));
        $statuses = MemberStatus::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->orderBy('sort_order')->get(['id', 'tenant_id', 'name']);
        $editableMemberIds = $access->represented($actor, $tenant, false, 'update')->pluck('clubora.members.id')->all();
        $ahvReadableIds = app(\App\ClubUnio\Services\MemberAhvAccess::class)->readableIds($actor, $tenant, $members->getCollection()->pluck('id')->all());

        return response()->view('clubunio.portal.members', compact('tenant', 'tenants', 'members', 'q', 'statuses', 'editableMemberIds', 'ahvReadableIds'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request)
    {
        Auth::guard('portal')->logout();
        $request->session()->forget(['clubunio.emergency.portal', 'clubunio.federated.portal']);
        if (config('clubunio-verein-oidc.only')) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return KeycloakLogout::redirect('clubunio-verein-oidc', $request);
        }
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('clubunio.portal.login');
    }
}
