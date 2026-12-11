<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{DB, Schema, Validator};
use Illuminate\Validation\Rule;

/** Additive AI permission: domain authorization and provider/privacy gates still apply. */
final class TenantAiPolicy
{
    private const CONTEXT = 'clubunio.ai.authorization';

    public function ready(): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.tenant_ai_policies');
    }

    private function rows(Tenant $tenant)
    {
        return DB::connection('clubunio')->table('clubora.tenant_ai_policies')->where('tenant_id', $tenant->id);
    }

    public function configured(Tenant $tenant, string $feature): bool
    {
        return $this->ready() && $this->rows($tenant)->where('feature', $feature)->where('audience', '!=', 'legacy')->exists();
    }

    /** Additive presentation hints; callers retain their ordinary module/domain checks. */
    public function capabilities(?Account $actor, Tenant $tenant): array
    {
        return array_combine(TenantAiFeatures::ALL, array_map(fn ($feature) => $this->allows($actor,$tenant,$feature), TenantAiFeatures::ALL));
    }

    public function chatOperations(?Account $actor, Tenant $tenant): array
    {
        $result=[];
        foreach (['translate','correct','friendly','shorten','check'] as $operation) {
            $result[$operation]=(bool) config('clubunio-mobile.ai.enabled') && $this->allows($actor,$tenant,'chat_'.$operation);
        }
        return $result;
    }

    public function snapshot(Tenant $tenant): array
    {
        $rows = $this->ready() ? $this->rows($tenant)->get()->keyBy('feature') : collect();
        $result = [];
        foreach (TenantAiFeatures::ALL as $feature) {
            $row = $rows->get($feature);
            $requiresApproval=$feature==='assistant' && !$this->legacyAssistantApproved();
            $result[$feature] = ['enabled' => (bool) ($row->enabled ?? !$requiresApproval), 'audience' => $row->audience ?? 'legacy',
                'roles' => $row ? json_decode($row->roles, true, flags: JSON_THROW_ON_ERROR) : [], 'revision' => (int) ($row->revision ?? 0)];
        }
        return $result;
    }

    public function snapshotPlatform(): array
    {
        $rows = Schema::connection('clubunio')->hasTable('clubora.platform_ai_policies')
            ? DB::connection('clubunio')->table('clubora.platform_ai_policies')->get()->keyBy('feature') : collect();
        $result = [];
        foreach (TenantAiFeatures::ALL as $feature) {
            $row = $rows->get($feature);
            $result[$feature] = ['enabled' => (bool) ($row->enabled ?? false), 'privacy_reviewed' => (bool) ($row->privacy_reviewed ?? false),
                'revision' => (int) ($row->revision ?? 0), 'legacy' => $row === null];
        }
        return $result;
    }

    public function savePlatform(Account $actor, array $input): void
    {
        $authorize = function () use ($actor): void {
            abort_unless(app(PlatformAdministrationService::class)->allowed($actor), 403);
            abort_if(request()->attributes->has('clubunio_impersonation') || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        };
        $authorize();
        $data = Validator::make($input, ['feature' => ['required', Rule::in(TenantAiFeatures::ALL)], 'enabled' => 'required|boolean',
            'privacy_reviewed' => 'required|boolean', 'revision' => 'required|integer|min:0'])->validate();
        abort_if($data['enabled'] && !$data['privacy_reviewed'], 422);
        DB::connection('clubunio')->transaction(function () use ($authorize, $actor, $data): void {
            $authorize();
            // One stable operator lock also serializes first-row creation.
            Account::withoutGlobalScopes()->orderBy('id')->lockForUpdate()->firstOrFail();
            $authorize();
            $table = DB::connection('clubunio')->table('clubora.platform_ai_policies');
            $row = (clone $table)->where('feature', $data['feature'])->lockForUpdate()->first();
            abort_unless((int) ($row->revision ?? 0) === (int) $data['revision'], 409);
            $table->updateOrInsert(['feature' => $data['feature']], ['enabled' => $data['enabled'], 'privacy_reviewed' => $data['privacy_reviewed'],
                'revision' => $data['revision'] + 1, 'actor_id' => $actor->id, 'updated_at' => now()]);
        });
    }

    public function platformAllows(string $feature): bool
    {
        if (config('clubunio-tenant-ai.emergency_stop',false)) return false;
        return $this->platformDecision($feature) ?? true;
    }

    private function legacyAssistantApproved(): bool
    {
        return config('clubunio-assistant.provider_enabled')===true && config('clubunio-assistant.privacy_reviewed')===true;
    }

    /** A new platform provider approval cannot silently activate clubs that never opted in. */
    public function providerApproved(Tenant $tenant,string $feature): bool
    {
        if (!$this->platformAllows($feature)) return false;
        $row=$this->ready()?$this->rows($tenant)->where('feature',$feature)->first():null;
        if ($row && !$row->enabled) return false;
        if ($feature!=='assistant') return true;
        $legacy=$this->legacyAssistantApproved();
        $platform=$this->platformDecision($feature)??$legacy;
        return $platform && ($legacy || ($row && $row->enabled));
    }

    /** Null means inherited business gates; an explicit reviewed row is authoritative. */
    public function platformDecision(string $feature): ?bool
    {
        if (config('clubunio-tenant-ai.emergency_stop',false)) return false;
        if (!Schema::connection('clubunio')->hasTable('clubora.platform_ai_policies')) return null;
        $row = DB::connection('clubunio')->table('clubora.platform_ai_policies')->where('feature', $feature)->first();
        return $row ? (bool) ($row->enabled && $row->privacy_reviewed) : null;
    }

    public function save(Account $actor, Tenant $tenant, array $input): void
    {
        abort_unless($this->ready(), 503);
        $authorize = function () use ($actor, $tenant): void {
            app(TenantAiConfiguration::class)->authorize($actor, $tenant);
        };
        $authorize();
        $data = Validator::make($input, ['feature' => ['required', Rule::in(TenantAiFeatures::ALL)],
            'enabled' => 'required|boolean', 'audience' => ['required', Rule::in(['legacy','all','roles'])],
            'roles' => 'present|array|max:8', 'roles.*' => ['required','distinct',Rule::in(TenantAiFeatures::ROLES)],
            'revision' => 'required|integer|min:0'])->validate();
        // Platform onboarding is never delegable to ordinary club roles.
        abort_if($data['feature'] === 'import_mapping', 403);
        abort_if($data['audience'] === 'roles' && !$data['roles'], 422);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $authorize, $data): void {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $authorize();
            $row = $this->rows($tenant)->where('feature', $data['feature'])->lockForUpdate()->first();
            abort_unless((int) ($row->revision ?? 0) === (int) $data['revision'], 409);
            $this->rows($tenant)->updateOrInsert(['tenant_id' => $tenant->id, 'feature' => $data['feature']],
                ['enabled' => $data['enabled'], 'audience' => $data['audience'], 'roles' => json_encode(array_values($data['roles']), JSON_THROW_ON_ERROR),
                    'revision' => $data['revision'] + 1, 'updated_at' => now()]);
            app(TenantAiConfiguration::class)->event($tenant, $actor, 'policy.'.$data['feature']);
        });
    }

    public function allows(?Account $actor, Tenant $tenant, string $feature): bool
    {
        abort_unless(in_array($feature, TenantAiFeatures::ALL, true), 422);
        if (!$this->platformAllows($feature)) return false;
        if ($feature === 'import_mapping' && (!$actor || !Schema::connection('clubunio')->hasTable('clubora.platform_admins')
            || !app(PlatformAdministrationService::class)->allowed($actor))) return false;
        $row = $this->ready() ? $this->rows($tenant)->where('feature', $feature)->first() : null;
        // Missing/legacy rows preserve existing domain rights; they never grant domain access.
        if (!$row) return true;
        if (!$row->enabled) return false;
        if ($feature === 'import_mapping') return true;
        if (!$actor || request()->attributes->has('clubunio_impersonation')
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY))) return false;
        $fresh = Account::withoutGlobalScopes()->whereKey($actor->id)->first();
        if (!$fresh?->active || $fresh->api_only || !Tenant::withoutGlobalScopes()->whereKey($tenant->id)->exists()) return false;
        $membership = app(KeycloakSportRole::class)->freshMembership($fresh, $tenant);
        if (!$membership) return false;
        if (in_array($row->audience, ['legacy','all'], true)) return true;
        if ($row->audience !== 'roles') return false;
        try { $allowed = json_decode($row->roles, true, flags: JSON_THROW_ON_ERROR); } catch (\Throwable) { return false; }
        if (!is_array($allowed)) return false;
        if (in_array($membership->role, $allowed, true)) return true;
        // Parent and member are additional current personal relationships, not manual grants.
        if (Schema::connection('clubunio')->hasTable('clubora.account_member_links')) {
            $links = DB::connection('clubunio')->table('clubora.account_member_links')->where('tenant_id', $tenant->id)
                ->where('account_id', $actor->id)->where('state', 'approved');
            if (in_array('member', $allowed, true) && app(MemberAccessService::class)->represented($fresh, $tenant, true, 'view')
                ->whereIn('clubora.members.id', (clone $links)->where('kind', 'self')->select('member_id'))->exists()) return true;
            if (in_array('parent', $allowed, true) && app(MemberAccessService::class)->represented($fresh, $tenant, false, 'view')
                ->whereIn('clubora.members.id', (clone $links)->where('kind', 'parent')->select('member_id'))->exists()) return true;
        }
        return in_array('clubhouse', $allowed, true) && Schema::connection('clubunio')->hasTable('clubora.clubhouse_grants')
            && DB::connection('clubunio')->table('clubora.clubhouse_grants')->where('tenant_id', $tenant->id)
                ->where('account_id', $actor->id)->where('active', true)->where(fn ($q) => $q->where('hours_write', true)->orWhere('menus_write', true)->orWhere('menus_publish', true))->exists();
    }

    public function authorize(?Account $actor, Tenant $tenant, string $feature): void
    {
        abort_unless($this->allows($actor, $tenant, $feature), 403);
        request()->attributes->set(self::CONTEXT, ['tenant' => (int) $tenant->id, 'actor' => $actor?->id, 'feature' => $feature]);
    }

    /** Revalidate context immediately at the shared provider boundary, including workers. */
    public function gateway(Tenant $tenant, string $task, ?string $expectedFeature = null): array
    {
        abort_if(config('clubunio-tenant-ai.emergency_stop',false), 503);
        $context = request()->attributes->get(self::CONTEXT);
        if (is_array($context) && $context['tenant'] === (int) $tenant->id && TenantAiFeatures::task($context['feature']) === $task
            && ($expectedFeature === null || $expectedFeature === $context['feature'])) {
            if ($context['feature']==='assistant') abort_unless($this->providerApproved($tenant,'assistant'),403);
            $actor = $context['actor'] ? Account::withoutGlobalScopes()->whereKey($context['actor'])->first() : null;
            $this->authorize($actor, $tenant, $context['feature']);
            return ['feature' => $context['feature'], 'actor_id' => $actor?->id];
        }
        // Old direct integrations retain legacy operation until policy migration.
        abort_if($this->ready() && $this->rows($tenant)->exists(), 403);
        if (Schema::connection('clubunio')->hasTable('clubora.platform_ai_policies')) {
            $features = array_values(array_filter(TenantAiFeatures::ALL, fn ($feature) => TenantAiFeatures::task($feature) === $task));
            abort_if(DB::connection('clubunio')->table('clubora.platform_ai_policies')->whereIn('feature', $features)->exists(), 403);
        }
        return [];
    }

    public function usageColumns(array $context): array
    {
        return $context && Schema::connection('clubunio')->hasColumn('clubora.tenant_ai_usage', 'feature') ? $context : [];
    }
}
