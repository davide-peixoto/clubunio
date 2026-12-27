<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{StageErpSites,ErpAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StageErpAuthorize
{
    private function authenticate(Request $request, int $tenant): void
    {
        abort_unless($request->getSchemeAndHttpHost()==='https://stage.clubunio.com',404);
        abort_unless(in_array($tenant, ErpAccess::PILOTS, true) && $tenant !== 253, 404);
        $binding=StageErpSites::binding($tenant, forRevocation: true);
        $token=$request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[0-9a-f]{64}$/D',$token)
            && hash_equals($binding['bridge_hash'],hash('sha256',$token)),401);
        $issuer='https://auth.clubunio.com/realms/clubunio';
        abort_unless(config('clubunio-verein-oidc.issuer')===$issuer && $request->input('issuer')===$issuer
            && $request->input('site')===$binding['site'],403);
    }

    public function sync(Request $request, int $tenant)
    {
        $this->authenticate($request, $tenant);
        $input = $request->validate([
            'tenant' => ['required', 'integer', 'in:'.$tenant],
            'updates' => 'sometimes|array|max:500',
            'updates.*.account' => 'required|integer|min:1|distinct',
            'updates.*.version' => 'required|integer|min:1',
            'updates.*.state' => 'required|in:active,disabled,lazy,error',
        ]);
        $db = DB::connection('clubunio');
        $rows = $db->transaction(function () use ($db, $input, $tenant) {
            $db->table('clubora.tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            foreach ($input['updates'] ?? [] as $ack) {
                $db->table('clubora.erp_access')->where('tenant_id', $tenant)
                    ->where('account_id', $ack['account'])->where('version', $ack['version'])
                    ->update(['erp_state' => $ack['state']]);
            }
            return ErpAccess::snapshot($tenant, requireActiveClient: true);
        });
        return response()->json(['rows' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request, int $tenant)
    {
        $this->authenticate($request, $tenant);
        abort_unless(is_string($request->input('subject')) && $request->input('subject') !== '', 403);
        $account = DB::connection('clubunio')->table('clubora.erp_access')
            ->where('tenant_id', $tenant)->where('subject', $request->input('subject'))->value('account_id');
        $grant = $account ? ErpAccess::grant($tenant, (int)$account) : null;
        abort_unless($grant && $grant->subject === $request->input('subject') && $grant->kc_state === 'active', 403);
        return response()->json([
            'account_id' => (int)$account, 'role' => $grant->profile,
            'roles' => ErpAccess::selected($grant), 'version' => (int)$grant->version,
        ])->header('Cache-Control', 'private, no-store');
    }
}
