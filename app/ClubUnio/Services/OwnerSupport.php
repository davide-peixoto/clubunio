<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Http\RequirePlatformAdministrator;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A request-local administrator capability. Never creates a tenant membership. */
class OwnerSupport
{
    public const KEY = 'clubunio_owner_support';
    public const CONTEXT = 'clubunio_owner_support_context';
    public const READ_SNAPSHOT = 'clubunio_owner_support_read_snapshot';

    public function table()
    {
        return DB::connection('clubunio')->table('clubora.owner_support_sessions');
    }

    public function context(): ?object
    {
        return app()->bound('request') ? request()->attributes->get(self::CONTEXT) : null;
    }

    public function active(): bool
    {
        return ($context = $this->context()) !== null && ! ($context->target_id ?? null);
    }

    public function allows(?Account $actor, ?Tenant $tenant): bool
    {
        $context = $this->context();
        $snapshot = request()->attributes->get(self::READ_SNAPSHOT);
        // Only a validated middleware GET may reuse its identity/tenant proof.
        // Mutations and subsequent requests always revalidate against the database.
        if (request()->isMethod('GET') && $context && $snapshot
            && $snapshot['context'] === $context && ! ($context->target_id ?? null)) {
            return $actor?->active && ! $actor->api_only && $tenant
                && (int) $actor->id === (int) $context->actor_id
                && (int) $tenant->id === (int) $context->tenant_id;
        }
        return $context && ! ($context->target_id ?? null) && $actor?->active && $tenant && ! $actor->api_only
            && (int) $context->actor_id === (int) $actor->id
            && (int) $context->tenant_id === (int) $tenant->id
            && app(PlatformAdministrationService::class)->allowed($actor)
            && $this->table()->where('id', $context->id)->where('actor_id', $actor->id)
                ->where('tenant_id', $tenant->id)->whereNull('ended_at')->exists();
    }

    public function tenant(Account $actor): ?Tenant
    {
        $context = $this->context();
        $snapshot = request()->isMethod('GET') ? request()->attributes->get(self::READ_SNAPSHOT) : null;
        $tenant = $context && ($snapshot['context'] ?? null) === $context ? $snapshot['tenant']
            : ($context ? Tenant::find($context->tenant_id) : null);
        if (! $this->allows($actor, $tenant)) return null;
        $tenant->setRelation('pivot', (new \Illuminate\Database\Eloquent\Relations\Pivot)->forceFill(['role' => 'admin']));
        return $tenant;
    }

    public function start(Request $request, Account $actor, Tenant $tenant, string $reason, ?int $targetId = null): string
    {
        abort_if($request->session()->has(ImpersonationService::KEY), 409, trans('owner_support.nested'));
        abort_if($request->session()->has(self::KEY), 409, trans('owner_support.already_active'));
        abort_if(app(TenantDomainService::class)->resolve($request), 404);
        $reason = trim($reason);
        abort_unless(mb_strlen($reason) >= 10 && mb_strlen($reason) <= 500, 422, trans('owner_support.reason_hint'));
        $id = (string) Str::uuid();
        $guard = PlatformOidcController::guard($request);
        $target = $targetId ? $this->target($targetId, $tenant) : null;
        $accountStamp = DB::connection('clubunio')->transaction(function () use ($id, $actor, $tenant, $reason, $guard, $target) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            $stamp = app(AccountSecurity::class)->stamp($actor->fresh());
            $this->table()->insert(['id' => $id, 'actor_id' => $actor->id, 'tenant_id' => $tenant->id,
                'reason' => $reason, 'auth_guard' => $guard, 'target_id' => $target?->id]);
            $this->audit($actor->id, $tenant->id, $id, 'start', ['target_id' => $target?->id]);
            return $stamp;
        });
        $request->session()->put(self::KEY, ['id' => $id, 'origin' => $request->getSchemeAndHttpHost(),
            'account_stamp' => $accountStamp, 'previous_context' => $request->session()->get('clubunio_context.'.$actor->id)]);
        // Rotating the context also invalidates previously opened mutation forms.
        $request->session()->put('clubunio_context.'.$actor->id, ['tenant' => $tenant->id, 'revision' => (string) Str::uuid()]);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        return $target && ! $target->canAccessTenant($tenant) ? '/portal/'.rawurlencode($tenant->slug).'/members' : '/';
    }

    public function target(int $id, Tenant $tenant): Account
    {
        $target = Account::whereKey($id)->where('active', true)->where('api_only', false)->first();
        $link = DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $id)->first();
        abort_unless($target && $link && ($target->canAccessTenant($tenant) || ($link->portal_enabled ?? false)), 403);
        return $target;
    }

    public function resolve(Request $request): object
    {
        $state = $request->session()->get(self::KEY);
        $row = is_array($state) && is_string($state['id'] ?? null) && Str::isUuid($state['id'])
            ? $this->table()->where('id', $state['id'])->first() : null;
        $guard = $row?->auth_guard;
        $actor = in_array($guard, ['platform', 'clubunio'], true) ? $request->user($guard) : null;
        $fresh = $actor?->fresh();
        $valid = $row && ! $row->ended_at && $actor && (int) $actor->id === (int) $row->actor_id
            && ($state['origin'] ?? null) === $request->getSchemeAndHttpHost()
            && ! app(TenantDomainService::class)->resolve($request)
            && app(PlatformAdministrationService::class)->allowed($actor)
            && Tenant::whereKey($row->tenant_id)->exists()
            && $fresh && is_string($state['account_stamp'] ?? null)
            && hash_equals(app(AccountSecurity::class)->stamp($fresh), $state['account_stamp']);
        if ($guard === 'platform') {
            $valid = $valid && $request->isSecure() && $request->getSchemeAndHttpHost() === config('clubunio-platform-oidc.origin')
                && (int) $request->session()->get('platform.oidc.expires') > time()
                && $this->platformSessionAccepted($request);
        } elseif (PlatformOidcController::required()) {
            $valid = false;
        }
        if (! $valid) {
            $this->stop($request, 'revoked');
            abort(403, trans('owner_support.revoked'));
        }
        if ($row->target_id) {
            // Revalidate the target account and its actual club access on every request.
            try { $this->target($row->target_id, Tenant::findOrFail($row->tenant_id)); }
            catch (\Throwable $error) {
                $this->stop($request, 'target_revoked');
                throw $error;
            }
        }
        return $row;
    }

    private function platformSessionAccepted(Request $request): bool
    {
        // Use the installed platform authentication policy. Canonical builds
        // require WebAssurance; a reviewed native runtime retains its own policy.
        // Never recreate the login policy or silently infer an MFA proof here.
        try {
            return app(RequirePlatformAdministrator::class)->handle($request, fn () => response('', 204))->getStatusCode() === 204;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return false;
        }
    }

    public function stop(Request $request, string $action = 'stop'): void
    {
        $state = $request->session()->pull(self::KEY);
        if (is_array($state) && is_string($state['id'] ?? null) && Str::isUuid($state['id'])) {
            $row = $this->table()->where('id', $state['id'])->first();
            if ($row && (int) $request->user($row->auth_guard)?->id === (int) $row->actor_id) {
                DB::connection('clubunio')->transaction(function () use ($row, $action) {
                    if ($this->table()->where('id', $row->id)->whereNull('ended_at')->update(['ended_at' => now()])) {
                        $this->audit($row->actor_id, $row->tenant_id, $row->id, $action);
                    }
                });
                $key = 'clubunio_context.'.$row->actor_id;
                $request->session()->forget($key);
                if (is_array($state['previous_context'] ?? null)) {
                    $previous = $state['previous_context'];
                    $previous['revision'] = (string) Str::uuid();
                    $request->session()->put($key, $previous);
                }
            }
        }
        $request->session()->regenerate();
        $request->session()->regenerateToken();
    }

    public function audit(int $actor, int $tenant, string $session, string $action, array $details = []): void
    {
        DB::connection('clubunio')->table('clubora.platform_changes')->insert(['actor_id' => $actor,
            'tenant_id' => $tenant, 'action' => 'support.'.$action,
            'details' => json_encode(['support_session' => $session] + $details, JSON_THROW_ON_ERROR)]);
    }
}
