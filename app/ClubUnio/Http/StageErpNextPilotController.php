<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\KeycloakAccountLinks;
use App\ClubUnio\Services\ErpAccess;
use App\ClubUnio\Services\StageErpSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StageErpNextPilotController
{
    private const STAGE = 'https://stage.clubunio.com';
    private const SITE = 'https://sv-sissach-erp-pilot-stage.clubunio.com';
    private const ISSUER = 'https://auth.clubunio.com/realms/clubunio';
    private const TENANT = 253;
    private const SLUG = 'sv-sissach-erpnext-pilot';

    public static function visible(?Account $account, ?int $tenant): bool
    {
        if ($tenant !== self::TENANT) {
            if (!$account || !$tenant || !self::enabled() || !StageErpSites::available($tenant, true)) return false;
            return ErpAccess::grant($tenant, (int)$account->getKey())?->kc_state === 'active';
        }
        return self::enabled()
            && $tenant === self::TENANT
            && self::role($account?->getKey()) !== null;
    }

    public function open(Request $request): RedirectResponse
    {
        self::requireStage($request);
        $actor = $request->user('clubunio');
        $tenant = $request->session()->get(app(\App\ClubUnio\Services\ActiveTenant::class)->key($request).'.tenant');
        abort_unless(!$request->attributes->get('clubunio_impersonation') && self::visible($actor, $tenant), 403);
        $origin = self::SITE;
        if ((int)$tenant !== self::TENANT) {
            $binding = StageErpSites::binding((int)$tenant);
            abort_unless(($binding['public_ready'] ?? false) === true, 403);
            $origin = $binding['origin'];
        }

        return redirect()->away($origin.'/api/method/clubunio_accounting.sso.start')
            ->header('Cache-Control', 'no-store');
    }

    private function authenticateBridge(Request $request): void
    {
        self::requireStage($request);
        $bearer = $request->bearerToken();
        abort_unless(is_string($bearer) && preg_match('/\A[0-9a-f]{64}\z/', $bearer)
            && hash_equals(config('clubunio-stage-erpnext-pilot.authorization_hash'), hash('sha256', $bearer)), 401);

    }

    public function sync(Request $request): JsonResponse
    {
        $this->authenticateBridge($request);
        $data=$request->validate(['tenant'=>'required|in:253','updates'=>'sometimes|array|max:500',
            'updates.*.account'=>'required|integer','updates.*.version'=>'required|integer',
            'updates.*.state'=>'required|in:active,disabled,lazy,error']);
        foreach ($data['updates'] ?? [] as $row) {
            DB::connection('clubunio')->table('clubora.erp_access')->where('tenant_id',self::TENANT)
                ->where('account_id',$row['account'])->where('version',$row['version'])
                ->update(['erp_state'=>$row['state']]);
        }
        return response()->json(['rows'=>ErpAccess::snapshot(self::TENANT)])->header('Cache-Control','no-store');
    }

    public function authorizeIdentity(Request $request, KeycloakAccountLinks $links): JsonResponse
    {
        $this->authenticateBridge($request);
        $identity = $request->validate([
            'issuer' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
        ]);
        abort_unless($identity['issuer'] === self::ISSUER, 403);

        $account = $links->accountId(self::ISSUER, $identity['subject']);
        $pilotAccount = ((array) config('clubunio-verein-oidc.subjects'))[$identity['subject']] ?? null;
        abort_if($account !== null && $pilotAccount !== null && $account !== $pilotAccount, 403);

        $account ??= $pilotAccount;
        $grant = is_int($account) ? self::role($account) : null;
        abort_unless($grant && $grant->subject === $identity['subject'], 403);

        $data=['account_id'=>$account,'role'=>$grant->profile];
        if ($request->boolean('versioned')) {
            $data['version']=(int)$grant->version;
            $data['roles']=ErpAccess::selected($grant);
        }
        return response()->json($data)
            ->header('Cache-Control', 'no-store');
    }

    private static function enabled(): bool
    {
        $hash = config('clubunio-stage-erpnext-pilot.authorization_hash');

        return config('app.url') === self::STAGE
            && config('clubunio-stage-erpnext-pilot.enabled') === true
            && config('clubunio-verein-oidc.issuer') === self::ISSUER
            && is_string($hash)
            && preg_match('/\A[0-9a-f]{64}\z/', $hash) === 1
            && (app()->environment('testing') || DB::connection('clubunio')->getDatabaseName() === 'clubunio_stage');
    }

    private static function requireStage(Request $request): void
    {
        abort_unless(self::enabled() && $request->getSchemeAndHttpHost() === self::STAGE, 404);
    }

    private static function role(?int $account): ?object
    {
        if ($account === null) {
            return null;
        }

        if (!DB::connection('clubunio')->table('clubora.tenants')->where('id', self::TENANT)
            ->where('slug', self::SLUG)->exists()) return null;
        return ErpAccess::grant(self::TENANT,$account);
    }
}
