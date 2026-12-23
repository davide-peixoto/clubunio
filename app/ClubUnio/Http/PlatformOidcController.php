<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\KeycloakAccountLinks;
use App\ClubUnio\Services\PlatformAdministrationService;
use App\ClubUnio\Services\KeycloakCodeExchange;
use App\ClubUnio\Services\KeycloakMobileAssurance;
use App\ClubUnio\Services\KeycloakWebAssurance;
use App\ClubUnio\Services\AccountSecurity;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\RegistrationApplicantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PlatformOidcController
{
    public static function requiresClubOidc(Account $account): bool
    {
        $config = config('clubunio-verein-oidc');
        return $config['enabled'] && !$config['legacy_allowed']
            && is_array($config['subjects']) && in_array((int) $account->id, $config['subjects'], true);
    }

    public static function required(): bool
    {
        return config('clubunio-verein-oidc.only')
            || (config('clubunio-platform-oidc.enabled') && !config('clubunio-platform-oidc.legacy_allowed'));
    }

    public static function guard(Request $request): string
    {
        return self::required() || (config('clubunio-platform-oidc.enabled') && $request->isSecure()
            && $request->getSchemeAndHttpHost() === config('clubunio-platform-oidc.origin')
            && $request->hasSession() && (int) $request->session()->get('platform.oidc.expires') > time()
            && $request->user('platform')) ? 'platform' : 'clubunio';
    }

    private function configuration(Request $request): array
    {
        $club = $request->routeIs('clubunio.verein.oidc.*');
        $config = config($club ? 'clubunio-verein-oidc' : 'clubunio-platform-oidc');
        if ($club && $config['enabled'] && $request->routeIs('clubunio.verein.oidc.start', 'clubunio.verein.oidc.callback', 'clubunio.verein.oidc.mobile', 'clubunio.verein.oidc.mobile.*')
            && $domain = app(\App\ClubUnio\Services\VereinOidcDomain::class)->configuration($request)) {
            $config = array_replace($config, $domain);
        }
        abort_unless($config['enabled'] && $request->isSecure() && $request->getSchemeAndHttpHost() === $config['origin'], 404);
        abort_unless($config['client'] && $config['secret'] && is_array($config['subjects'])
            && ($config['subjects'] || $club), 503);
        return $config + ['guard' => $club ? 'clubunio' : 'platform',
            'callback' => $config['origin'].($club ? '/vereinslogin/oidc/callback' : '/platform/oidc/callback')];
    }

    public function start(Request $request, ?array $linkedPair = null, bool $forceFreshAuthentication = false)
    {
        $config = $this->configuration($request);
        $roleMfa = $config['guard'] === 'clubunio' && app(\App\ClubUnio\Services\RoleMfaPolicy::class)->enabled();
        $stepUp = $roleMfa ? $request->session()->pull('clubunio.oidc.step_up') : null;
        if ($stepUp !== null) {
            abort_unless(is_array($stepUp) && ($stepUp['expires'] ?? 0) >= time(), 403);
        }
        $invitation = null;
        $pair = $stepUp['pair'] ?? $linkedPair;
        $platformMigration = $request->routeIs('clubunio.verein.oidc.platform-migration');
        abort_if($platformMigration && !\App\ClubUnio\Services\PlatformAdminKeycloakLink::configured(), 404);
        if ($request->routeIs('clubunio.verein.oidc.mobile.start', 'clubunio.verein.oidc.mobile.native')) {
            abort_unless($config['mobile_enabled'], 404);
            $native = $request->routeIs('clubunio.verein.oidc.mobile.native');
            app(KeycloakMobilePairingController::class)->validPair($request, $native);
            $pair = $request->only(['pair', 'confirmation']) + ['native' => $native];
        }
        if ($request->routeIs('clubunio.verein.oidc.invite.accept')) {
            abort_unless($config['invites_enabled'], 404);
            $secret = $request->input('invitation');
            abort_unless(is_string($secret) && preg_match('/\A[0-9a-f]{64}\z/', $secret), 403);
            $invitation = hash('sha256', $secret);
        }
        $freshAuthentication = $forceFreshAuthentication || $invitation !== null || $pair !== null || $platformMigration || $stepUp !== null;
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $request->session()->put($config['guard'].'.oidc.pending', compact('state','nonce','verifier','invitation','pair','platformMigration') + [
            'expires' => time() + 300, 'callback' => $config['callback'], 'client' => $config['client'],
            'step_up' => $stepUp, 'fresh_authentication' => $freshAuthentication,
        ]);

        $level = $pair !== null ? KeycloakMobileAssurance::level()
            : KeycloakWebAssurance::requiredLevel($config['guard'] === 'platform');
        abort_if($level === null, 503);
        $strong = ! $roleMfa || $platformMigration || $stepUp !== null;
        return redirect()->away($config['issuer'].'/protocol/openid-connect/auth?'.http_build_query([
            'response_type' => 'code', 'scope' => 'openid', 'client_id' => $config['client'],
            'redirect_uri' => $config['callback'], 'state' => $state, 'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
            'ui_locales' => app()->getLocale(),
            ...($forceFreshAuthentication || $invitation !== null || ($pair !== null && $stepUp === null) || $platformMigration ? ['prompt' => 'login'] : []),
            ...($strong ? ['claims' => json_encode(['id_token' => ['acr' => ['essential' => true, 'values' => [$level]]]], JSON_THROW_ON_ERROR)] : []),
            // Role step-up follows a verified first factor: retain the existing
            // five-minute freshness contract without asking for that factor twice.
            ...($freshAuthentication || ! config('clubunio-web-sso.enabled', false)
                ? ['max_age' => $stepUp !== null && ! $forceFreshAuthentication && config('clubunio-web-sso.enabled', false) ? 300 : 0] : []),
        ]))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function mobile(Request $request)
    {
        $config = $this->configuration($request);
        abort_unless(KeycloakMobilePairingController::available($config['origin']), 404);
        $pair = $request->validate(['pair' => 'required|uuid'])['pair'];

        return response()->view('clubunio.keycloak-mobile', compact('pair'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function invitation(Request $request)
    {
        abort_unless($this->configuration($request)['invites_enabled'], 404);

        return response()->view('clubunio.keycloak-invitation')
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function registrationAppReturn(Request $request, string $origin, int $tenant, array $context = [])
    {
        $languages = app(\App\ClubUnio\Services\LanguagePreferences::class);
        $locale = $languages->resolve($request->getPreferredLanguage(array_keys($languages->enabled())));
        $return = \Illuminate\Support\Facades\URL::temporarySignedRoute('clubunio.registration.app-return', now()->addMinutes(10),
            ['locale'=>$locale,'club'=>$tenant] + $context, absolute:false);
        return redirect()->to($origin.$return)
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function callback(Request $request, PlatformAdministrationService $platform)
    {
        // Email verification returns to the exact URI already allowed by the
        // client. No code/state means navigation only, never authentication.
        $ids = config('clubunio-verein-oidc.automatic_identity_tenant_ids', []);
        $origin = $request->getSchemeAndHttpHost();
        if ($request->isMethod('GET') && $request->query->count() === 0
            && $request->routeIs('clubunio.verein.oidc.callback')) {
            $domain = app(\App\ClubUnio\Mobile\MobilePublicIdentityPolicy::class)->keycloakRegistrationDomain($origin);
            $customTenant = $domain ? (int) $domain['tenant']->id : null;
            if ($customTenant !== null && in_array($customTenant, $ids, true)) {
                return $this->registrationAppReturn($request, $origin, $customTenant, ['registration_origin'=>$origin]);
            }
            if (count($ids) === 1 && $origin === config('clubunio-verein-oidc.origin')) {
                return $this->registrationAppReturn($request, $origin, (int) $ids[0]);
            }
        }
        $config = $this->configuration($request);
        // Android may resume the completed browser flow with a new code or an error.
        // Handle it before pulling any newer login. Never repeat the app handoff.
        $mobileState = $request->query('state');
        $mobileFingerprint = $config['guard'] === 'clubunio' && $request->isMethod('GET')
            && is_string($mobileState) && $mobileState !== ''
            ? hash('sha256', serialize([$config['callback'], $config['client'], $config['issuer'], $mobileState]))
            : null;
        $finished = $request->session()->get('clubunio.oidc.mobile_return');
        if ($mobileFingerprint !== null && is_array($finished) && ($finished['expires'] ?? 0) > time()
            && hash_equals($finished['fingerprint'], $mobileFingerprint)
            && ($request->query('iss') === null || $request->query('iss') === $config['issuer'])) {
            return response()->view('clubunio.keycloak-mobile', ['pair' => null, 'handedOff' => true])
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
                ->header('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        }
        $pending = $request->session()->pull($config['guard'].'.oidc.pending');
        $state = $request->query('state');
        $code = $request->query('code');
        abort_unless(is_array($pending) && $pending['expires'] >= time() && is_string($state)
            && hash_equals($pending['state'], $state) && is_string($code) && $code !== '' && strlen($code) <= 4096, 403);
        abort_if($request->query('iss') !== null && $request->query('iss') !== $config['issuer'], 403);
        if (isset($config['tenant']) || isset($pending['callback'])) {
            abort_unless(($pending['callback'] ?? null) === $config['callback']
                && ($pending['client'] ?? null) === $config['client'], 403);
        }
        $exchange = app(KeycloakCodeExchange::class);
        $claims = $exchange->verify($config, $code, $pending['verifier'], $pending['nonce']);
        $webTokens = $exchange instanceof KeycloakCodeExchange ? $exchange->webTokens() : null;
        $club = $config['guard'] === 'clubunio';
        $roleMfa = $club && app(\App\ClubUnio\Services\RoleMfaPolicy::class)->enabled();
        $level = is_array($pending['pair'] ?? null) ? KeycloakMobileAssurance::level()
            : KeycloakWebAssurance::requiredLevel(!$club);
        abort_if($level === null, 503);
        $freshAuthentication = ($pending['fresh_authentication'] ?? true) === true;
        $acceptedMfa = $freshAuthentication
            ? KeycloakMobileAssurance::accepts($claims, $level, time())
            : KeycloakWebAssurance::acceptsAuthentication($claims, $level);
        $socialWeb = !is_array($pending['pair'] ?? null)
            && \App\ClubUnio\Services\KeycloakWebSocialLogin::accepts($claims);
        $clubWebAccepted = $club && ($acceptedMfa || $socialWeb);
        if ($freshAuthentication) {
            abort_unless(is_int($claims->auth_time ?? null) && $claims->auth_time >= time() - 300 && $claims->auth_time <= time() + 10, 403);
        }
        if (! $roleMfa || ($pending['platformMigration'] ?? false) === true || ($pending['step_up'] ?? null) !== null) {
            abort_unless($acceptedMfa || $socialWeb, 403);
        } else {
            abort_unless(KeycloakWebAssurance::acceptsAuthentication($claims), 403);
        }
        if ($club && ($pending['platformMigration'] ?? false) === true) {
            $actor = app(\App\ClubUnio\Services\PlatformAdminKeycloakLink::class)->resolve($claims, $socialWeb);
            abort_unless($actor, 403);
            $assurance = KeycloakWebAssurance::proof($actor, $claims, true);
            Auth::guard('platform')->login($actor);
            $request->session()->regenerate();
            $request->session()->put('platform.oidc.expires', KeycloakWebAssurance::expires($claims));
            $request->session()->put('platform.oidc.assurance', $assurance);
            \App\ClubUnio\Services\KeycloakWebActivity::remember($request, 'platform', $webTokens);

            return redirect()->route('clubunio.platform.index')->header('Cache-Control', 'no-store');
        }
        $links = app(KeycloakAccountLinks::class);
        $id = $config['subjects'][$claims->sub] ?? null;
        // An unlinked subject's earlier logout cannot yet resolve to a local account.
        // First linking therefore never authorizes a session with the linking token.
        $linkedBefore = $id !== null || ($club
            && $links->accountId($claims->iss, $claims->sub) !== null);
        // Disabling new invitations must not revoke an already verified identity link.
        if ($club) {
            if (is_string($pending['invitation'] ?? null)) {
                $id = (int) $links->accept($pending['invitation'], $claims, $clubWebAccepted)->id;
            } elseif ($id === null) {
                $id = $links->accountId($claims->iss, $claims->sub);
                if ($id === null) {
                    $id = app(RegistrationApplicantService::class)->activate($claims, $config['tenant'] ?? null);
                }
                if ($id === null && $config['invites_enabled'] && !isset($config['tenant']) && !is_array($pending['pair'] ?? null)) {
                    $id = app(\App\ClubUnio\Services\PlatformKeycloakMigration::class)->activate($claims, $clubWebAccepted);
                }
            }
        }
        if ($club && !$linkedBefore && is_int($id) && $id > 0) {
            return $this->start($request, is_array($pending['pair'] ?? null) ? $pending['pair'] : null, true);
        }
        $actor = is_int($id) && $id > 0 ? Account::find($id) : null;
        if ($club && $actor !== null) {
            app(\App\ClubUnio\Services\AutomaticClubIdentity::class)->verifiedLogin($actor,$claims,$config['tenant'] ?? null);
            $actor->refresh();
        }
        if ($roleMfa && $actor?->active && ! $actor->api_only) {
            if ($stepUp = ($pending['step_up'] ?? null)) {
                abort_unless(($stepUp['account_id'] ?? null) === (int) $actor->id && ($stepUp['subject'] ?? null) === $claims->sub, 403);
            }
            if (KeycloakWebAssurance::requiresMfa($actor) && ! $clubWebAccepted) {
                $request->session()->put('clubunio.oidc.step_up', ['account_id' => (int) $actor->id,
                    'subject' => $claims->sub, 'pair' => $pending['pair'] ?? null, 'expires' => time() + 300]);

                return $this->start($request);
            }
        }
        $applications = $club && $actor?->active && ! $actor->api_only
            ? app(RegistrationApplicantService::class)->applications($actor, $config['tenant'] ?? null) : [];
        // Status-only identities must not gain member-parent links as a login side effect.
        if ($club && $actor?->active && ! $actor->api_only
            && !app(RegistrationApplicantService::class)->isApplicantOnly($actor)
            && (($config['subjects'][$claims->sub] ?? null) === (int) $actor->id
                || $links->accountId($claims->iss, $claims->sub) === (int) $actor->id)) {
            app(\App\ClubUnio\Services\ParentAccessService::class)->verifiedLogin($actor, $claims, $config['tenant'] ?? null);
        }
        $pairing = $club && is_array($pending['pair'] ?? null);
        if (isset($config['tenant']) && $pairing) {
            abort_unless($actor?->active && ! $actor->api_only
                && (app(MemberAccessService::class)->canEnter($actor, $config['tenant']) || $applications !== []), 403);
        }
        if ($pairing) {
            abort_unless($config['mobile_enabled'] && $actor?->active
                && ! $actor->api_only && (($config['subjects'][$claims->sub] ?? null) === (int) $actor->id
                    || $links->accountId($claims->iss, $claims->sub) === (int) $actor->id), 403);
            abort_unless($actor->tenants()->get()->contains(fn ($tenant) => app(MemberAccessService::class)->canEnter($actor, $tenant))
                || $applications !== [], 403);
            $returnSecret = app(KeycloakMobilePairingController::class)->complete($pending['pair'], $actor, $claims, $config['origin']);
            if ($returnSecret !== null) {
                $scheme = $config['mobile_callback_scheme'] ?? 'clubunio-auth';
                if ($mobileFingerprint !== null && ($pending['pair']['native'] ?? false) === true) {
                    $request->session()->put('clubunio.oidc.mobile_return', [
                        'fingerprint' => $mobileFingerprint, 'expires' => time() + 600,
                    ]);
                }
                return redirect()->away($scheme.'://signin?'.http_build_query([
                    'pair' => $pending['pair']['pair'], 'return_secret' => $returnSecret,
                ]))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
            }

            return response()->view('clubunio.keycloak-mobile', ['pair' => null])
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        $statusOnly = $club && $applications !== [] && $actor?->active && ! $actor->api_only && ! $actor->hasBackofficeTenant()
            && !(isset($config['tenant']) ? app(MemberAccessService::class)->canEnter($actor, $config['tenant'])
                : $actor->tenants()->get()->contains(fn ($tenant) => app(MemberAccessService::class)->canEnter($actor, $tenant)));
        if ($statusOnly) {
            $local = app(AccountSecurity::class);
            abort_if(!$clubWebAccepted && $local->requiresStrongLogin($actor), 403);
            $assurance = KeycloakWebAssurance::proof($actor, $claims);
            Auth::guard('portal')->login($actor);
            $request->session()->forget(['clubunio.emergency.portal', 'clubunio.federated.portal']);
            $request->session()->regenerate();
            $request->session()->put('portal.oidc.assurance', $assurance);
            \App\ClubUnio\Services\KeycloakWebActivity::remember($request, 'portal', $webTokens);
            $request->session()->put('portal.oidc.account', (int) $actor->id);
            $request->session()->put('portal.oidc.subject', $claims->sub);
            $request->session()->put('portal.oidc.origin', $config['origin']);
            $request->session()->put('portal.oidc.expires', KeycloakWebAssurance::expires($claims));
            if ($clubWebAccepted || $roleMfa) {
                $request->session()->put('clubunio.federated.portal', [
                    'id' => (int) $actor->id, 'subject' => $claims->sub, 'stamp' => $local->stamp($actor),
                    'expires' => KeycloakWebAssurance::expires($claims),
                ]);
            }

            return redirect()->route('clubunio.applicant.status')
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        if (isset($config['tenant'])) {
            abort_unless($actor?->active && ! $actor->api_only && app(MemberAccessService::class)->canEnter($actor, $config['tenant']), 403);
        }
        if ($club && $config['invites_enabled'] && $actor?->active && ! $actor->api_only && ! $actor->hasBackofficeTenant()) {
            $local = app(AccountSecurity::class);
            abort_if(!$clubWebAccepted && $local->requiresStrongLogin($actor), 403);
            $tenant = $actor->tenants()->get()->first(fn ($tenant) => app(MemberAccessService::class)->canEnter($actor, $tenant));
            abort_unless($tenant, 403);
            $assurance = KeycloakWebAssurance::proof($actor, $claims);
            Auth::guard('portal')->login($actor);
            $request->session()->forget(['clubunio.emergency.portal', 'clubunio.federated.portal']);
            $request->session()->regenerate();
            $request->session()->put('portal.oidc.assurance', $assurance);
            \App\ClubUnio\Services\KeycloakWebActivity::remember($request, 'portal', $webTokens);
            $request->session()->put('portal.oidc.account', (int) $actor->id);
            $request->session()->put('portal.oidc.subject', $claims->sub);
            $request->session()->put('portal.oidc.origin', $config['origin']);
            $request->session()->put('portal.oidc.expires', KeycloakWebAssurance::expires($claims));
            if ($clubWebAccepted || $roleMfa) {
                $request->session()->put('clubunio.federated.portal', [
                    'id' => (int) $actor->id, 'subject' => $claims->sub, 'stamp' => $local->stamp($actor),
                    'expires' => KeycloakWebAssurance::expires($claims),
                ]);
            }

            return redirect()->route('clubunio.portal.members', ['tenant' => $tenant->slug])
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        abort_unless($club ? ($actor?->active && !$actor->api_only && $actor->hasBackofficeTenant()) : $platform->allowed($actor), 403);
        $assurance = KeycloakWebAssurance::proof($actor, $claims, !$club);
        Auth::guard($config['guard'])->login($actor);
        $request->session()->regenerate();
        $request->session()->put($config['guard'].'.oidc.expires', KeycloakWebAssurance::expires($claims));
        $request->session()->put($config['guard'].'.oidc.assurance', $assurance);
        \App\ClubUnio\Services\KeycloakWebActivity::remember($request, $config['guard'], $webTokens);
        if ($club) {
            $request->session()->put('clubunio.oidc.account', (int) $actor->id);
            $request->session()->put('clubunio.oidc.subject', $claims->sub);
            $request->session()->put('clubunio.oidc.origin', $config['origin']);
        }
        return ($club ? redirect('/') : redirect()->route('clubunio.platform.index'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
