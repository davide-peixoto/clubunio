"""Admission delta for an exact native OIDC variant, preserving legacy pairing and stricter callbacks."""
import hashlib

STAGE = '488babe178b0ab4dc4f9544206b8a37542fcdd48ca946af1427ca133b5c61a9e'
WEB = '7e22b459a832eee970ef2ebc80ac6c46988dcfdc201013d51bbc85364336f01c'


def web(native):
    assert hashlib.sha256(native).hexdigest() == WEB
    value = native.decode().replace('\r\n', '\n')
    anchor = "        if ($request->routeIs('clubunio.verein.oidc.*')) return $this->next($request, $next);"
    assert value.count(anchor) == 1
    # The single-purpose controller independently enforces host, subject, fresh account/session proof and grant.
    return value.replace(anchor, anchor+"\n        if ($request->routeIs('clubunio.applicant.status')) return $this->next($request, $next);", 1).encode()


def adapt(native, feature):
    assert hashlib.sha256(native).hexdigest() == STAGE
    value = native.decode().replace('\r\n', '\n')

    def replace(old, new):
        nonlocal value
        assert value.count(old) == 1, 'Native OIDC anchor changed'
        value = value.replace(old, new, 1)

    replace('use App\\ClubUnio\\Services\\MemberAccessService;', 'use App\\ClubUnio\\Services\\MemberAccessService;\nuse App\\ClubUnio\\Services\\RegistrationApplicantService;')
    replace('public function start(Request $request)', 'public function start(Request $request, ?array $linkedPair = null, bool $forceFreshAuthentication = false)')
    replace("$pair = $stepUp['pair'] ?? null;", "$pair = $stepUp['pair'] ?? $linkedPair;")
    replace('$freshAuthentication = $invitation !== null', '$freshAuthentication = $forceFreshAuthentication || $invitation !== null')
    replace("...($invitation !== null || $pair !== null || $platformMigration ? ['prompt' => 'login'] : []),", "...($forceFreshAuthentication || $invitation !== null || $pair !== null || $platformMigration ? ['prompt' => 'login'] : []),")
    replace("$id = $links->accountId($claims->iss, $claims->sub);\n            }", "$id = $links->accountId($claims->iss, $claims->sub);\n                if ($id === null) $id = app(RegistrationApplicantService::class)->activate($claims, $config['tenant'] ?? null);\n            }")
    replace("if ($club && !$linkedBefore && is_int($id) && $id > 0 && !is_array($pending['pair'] ?? null)) {\n            return $this->start($request);", "if ($club && !$linkedBefore && is_int($id) && $id > 0) {\n            return $this->start($request, is_array($pending['pair'] ?? null) ? $pending['pair'] : null, true);")
    parent = "        if ($club && $actor?->active && ! $actor->api_only\n            && (($config['subjects'][$claims->sub] ?? null) === (int) $actor->id"
    replace(parent, "        $applications = $club && $actor?->active && !$actor->api_only ? app(RegistrationApplicantService::class)->applications($actor, $config['tenant'] ?? null) : [];\n" + parent.replace("            && ((", "            && !app(RegistrationApplicantService::class)->isApplicantOnly($actor)\n            && (("))
    bound = "        if (isset($config['tenant'])) {\n            abort_unless($actor?->active && !$actor->api_only && app(MemberAccessService::class)->canEnter($actor, $config['tenant']), 403);\n        }\n"
    replace(bound, "        if (isset($config['tenant']) && is_array($pending['pair'] ?? null)) {\n            abort_unless($actor?->active && !$actor->api_only && (app(MemberAccessService::class)->canEnter($actor, $config['tenant']) || $applications !== []), 403);\n        }\n")
    replace("abort_unless($config['mobile_enabled'] && $actor?->active && !$actor->api_only && $actor->tenants()->get()\n                    ->contains(fn ($tenant) => app(MemberAccessService::class)->canEnter($actor, $tenant)), 403);", "abort_unless($config['mobile_enabled'] && $actor?->active && !$actor->api_only && ($actor->tenants()->get()\n                    ->contains(fn ($tenant) => app(MemberAccessService::class)->canEnter($actor, $tenant)) || $applications !== []), 403);")
    text = feature.decode()
    start = text.index('        $statusOnly = ')
    end = text.index("        if (isset($config['tenant'])) {", start)
    normal = "        if ($club && ($webMfa || $roleMfa) && $actor?->active && ! $actor->api_only && ! $actor->hasBackofficeTenant()) {"
    replace(normal, text[start:end] + bound + normal)
    assert 'StrongLoginController::class)->completeKeycloakPair' in value
    assert "($pending['callback'] ?? null) === $config['callback']" in value
    assert "config('clubunio-verein-oidc.only') || ($config" in value
    return value.encode()
