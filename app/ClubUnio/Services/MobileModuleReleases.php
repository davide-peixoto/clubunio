<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant, MobileModuleRelease};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Carbon\CarbonImmutable;

/** Release audience is an additional restriction, never a business permission. */
final class MobileModuleReleases
{
    public const MODULES = MobileModuleSettings::MODULES + [
        'Anlagenstatus'=>'app-modules.facility_status',
        'Platzreservationen'=>'app-modules.pitch_reservations',
        'ChatUebersetzung'=>'app-modules.chat_translation',
    ];
    public function enabled(): bool
    {
        return config('clubunio-mobile.module_releases_enabled', false) === true;
    }

    public function ready(): bool
    {
        return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.mobile_module_releases');
    }

    public function allows(Account $actor, Tenant $tenant, string $key): bool
    {
        return in_array($key, $this->allowedKeys($actor,$tenant,[$key]), true);
    }

    public function allowedKeys(Account $actor, Tenant $tenant, array $keys): array
    {
        $keys=array_values(array_intersect($keys,array_keys(self::MODULES)));
        if (! $this->enabled()) return array_values(array_diff($keys, ['Penalty']));
        if (! $actor->active || $actor->api_only || ! $this->ready()) return [];
        $db=DB::connection('clubunio');
        $link=$db->table('clubora.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->first();
        if (! $link) return [];
        $rows=MobileModuleRelease::withoutGlobalScopes()->where('tenant_id',$tenant->id)->whereIn('module_key',$keys)->get()->keyBy('module_key');
        $now = CarbonImmutable::now();
        return array_values(array_filter($keys,function($key) use($rows,$actor,$link,$now){
            $row=$rows->get($key);
            if ($key === 'Penalty' && (! $row?->starts_at || ! $row->ends_at
                || $now->lt($row->starts_at) || $now->gte($row->ends_at))) return false;
            if (! $row) return $key!=='Chat';
            if ($row->mode==='off') return false;
            if ($row->mode==='all') return true;
            if ($row->mode!=='pilot') return false;
            return in_array((int)$actor->id,$row->account_ids??[],true)
                || in_array($link->role,$row->roles??[],true)
                || (($link->mobile_profile_id??null)!==null && in_array((int)$link->mobile_profile_id,$row->profile_ids??[],true))
                || ($link->role==='profile' && in_array((int)($link->access_profile_id??0),$row->profile_ids??[],true));
        }));
    }

    public function restrictContacts($query, Tenant $tenant, string $account='candidate', string $membership='membership')
    {
        if (! $this->enabled()) return $query;
        if (! $this->ready()) return $query->whereRaw('1=0');
        $row=MobileModuleRelease::where('tenant_id',$tenant->id)->where('module_key','Chat')->first();
        if (! $row || $row->mode==='off') return $query->whereRaw('1=0');
        $profile="COALESCE($membership.mobile_profile_id, CASE WHEN $membership.role='profile' THEN $membership.access_profile_id END)";
        $query->where(function($q) use($tenant,$profile){
            $q->whereRaw($profile.' IS NULL')->orWhereExists(fn($p)=>$p->selectRaw('1')->from('clubora.access_profiles as chat_profile')
                ->where('chat_profile.tenant_id',$tenant->id)->where('chat_profile.active',true)->whereRaw('chat_profile.id='.$profile)
                ->where(fn($p)=>$p->whereNull('chat_profile.mobile_modules')->orWhereJsonContains('chat_profile.mobile_modules','Chat')));
        });
        if ($row->mode==='all') return $query;
        if ($row->mode!=='pilot') return $query->whereRaw('1=0');
        return $query->where(fn($q)=>$q->whereIn($account.'.id',$row->account_ids??[])->orWhereIn($membership.'.role',$row->roles??[])
            ->orWhereIn(DB::raw($profile),$row->profile_ids??[]));
    }

    public function save(Account $actor, Tenant $tenant, ?int $id, array $input): MobileModuleRelease
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->enabled() && $this->ready() && app(AccountAdministrationService::class)->allowed($actor, $tenant), 403);
            $scheduled = ($input['module_key'] ?? null) === 'Penalty' && ($input['mode'] ?? null) !== 'off';
            $data = Validator::make($input, [
                'module_key' => ['required', Rule::in(array_keys(self::MODULES))],
                'mode' => ['required', Rule::in(['off', 'pilot', 'all'])],
                'starts_at' => $scheduled ? ['required', 'date'] : ['exclude'],
                'ends_at' => $scheduled ? ['required', 'date', 'after:starts_at'] : ['exclude'],
                'roles' => 'present|array|max:20', 'roles.*' => ['string', 'distinct', Rule::in(['admin','office','technical_lead','trainer','member','parent','player','profile'])],
                'profile_ids' => 'present|array|max:100', 'profile_ids.*' => 'integer|min:1|distinct',
                'account_ids' => 'present|array|max:200', 'account_ids.*' => 'integer|min:1|distinct',
                'revision' => 'required|integer|min:0', 'reason' => 'required|string|min:10|max:500',
            ], [], [
                'starts_at' => trans('app-modules.starts_at'),
                'ends_at' => trans('app-modules.ends_at'),
            ])->validate();
            $db = DB::connection('clubunio');
            foreach ($data['profile_ids'] as $profile) {
                abort_unless($db->table('clubora.access_profiles')->where('tenant_id', $tenant->id)->where('id', $profile)->where('active', true)->exists(), 422);
            }
            foreach ($data['account_ids'] as $account) {
                abort_unless($db->table('clubora.tenant_accounts as m')->join('clubora.accounts as a','a.id','=','m.account_id')
                    ->where('m.tenant_id',$tenant->id)->where('m.account_id',$account)->where('a.active',true)->where('a.api_only',false)->exists(), 422);
            }
            $row = $id ? MobileModuleRelease::where('tenant_id',$tenant->id)->lockForUpdate()->findOrFail($id) : new MobileModuleRelease;
            if ($id && ($row->module_key !== $data['module_key'] || $row->revision !== (int) $data['revision'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['revision'=>trans('app-modules.conflict')]);
            }
            abort_if(! $id && ((int) $data['revision'] !== 0 || MobileModuleRelease::where('tenant_id',$tenant->id)->where('module_key',$data['module_key'])->exists()), 409);
            $auditFields = ['module_key','mode','roles','profile_ids','account_ids','revision'];
            if ($data['module_key'] === 'Penalty') {
                array_push($auditFields, 'starts_at', 'ends_at');
                $window = [
                    'starts_at' => $scheduled ? CarbonImmutable::parse($data['starts_at'])->utc() : null,
                    'ends_at' => $scheduled ? CarbonImmutable::parse($data['ends_at'])->utc() : null,
                ];
                if ($scheduled) {
                    $db->table('clubora.mobile_module_options')->insertOrIgnore([
                        'tenant_id'=>$tenant->id, 'key'=>'Penalty', 'name'=>self::MODULES['Penalty'], 'active'=>true,
                    ]);
                }
            }
            $before = $id ? $row->only($auditFields) : null;
            $row->forceFill(['tenant_id'=>$tenant->id,'module_key'=>$data['module_key'],'mode'=>$data['mode'],
                'roles'=>array_values($data['roles']), 'profile_ids'=>array_map('intval',$data['profile_ids']),
                'account_ids'=>array_map('intval',$data['account_ids']), 'revision'=>($row->revision ?? 0)+1] + ($window ?? []))->save();
            $db->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'object_type'=>'mobile_module_releases','object_id'=>$row->id,
                'before_value'=>json_encode($before,JSON_THROW_ON_ERROR),'after_value'=>json_encode($row->only($auditFields)+['reason'=>$data['reason']],JSON_THROW_ON_ERROR)]);
            return $row;
        });
    }
}
