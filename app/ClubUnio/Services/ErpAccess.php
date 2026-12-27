<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

final class ErpAccess
{
    public const ROLES = ['none', 'office', 'bookkeeper', 'admin'];

    // Explicit Stage pilot scope. Adding a tenant also requires a verified site binding.
    public const PILOTS = [253, 264];

    public const MODULES = ['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin'];

    public static function selected(object $row): array
    {
        return isset($row->module_roles) ? explode(',', $row->module_roles)
            : ($row->profile === 'none' ? [] : [$row->profile]);
    }

    private static function db() { return DB::connection('clubunio'); }

    public static function manager(int $tenant, int $actor): bool
    {
        return self::db()->table('clubora.tenant_accounts as m')
            ->join('clubora.accounts as a', 'a.id', '=', 'm.account_id')
            ->where('m.tenant_id', $tenant)->where('m.account_id', $actor)
            ->where('m.role', 'admin')->where('a.active', true)->where('a.api_only', false)->exists();
    }

    public static function subject(int $account): ?string
    {
        $issuer = config('clubunio-verein-oidc.issuer');
        $links = self::db()->table('clubora.keycloak_account_links')->where('issuer',$issuer);
        $map = (array) config('clubunio-verein-oidc.subjects');
        $subjects = array_unique(array_merge((clone $links)->where('account_id',$account)->pluck('subject')->all(),
            array_keys(array_filter($map, fn ($id) => (int) $id === $account))));
        if (count($subjects) !== 1) return null;
        $sub = reset($subjects);
        if (! is_string($sub) || $sub === '' || (int)($map[$sub] ?? $account) !== $account
            || $links->where('subject',$sub)->where('account_id','<>',$account)->exists()) return null;
        return $sub;
    }

    public static function grant(int $tenant, int $account): ?object
    {
        if (!ErpModuleLicense::enabled($tenant)) return null;
        $grant = self::db()->table('clubora.erp_access as g')
            ->join('clubora.tenant_accounts as m','m.id','=','g.membership_id')
            ->join('clubora.accounts as a','a.id','=','m.account_id')
            ->where('g.tenant_id',$tenant)->where('m.tenant_id',$tenant)
            ->where('g.account_id',$account)->where('m.account_id',$account)
            ->where('a.active',true)->where('a.api_only',false)
            ->whereIn('g.profile',['office','bookkeeper','admin'])->select('g.*')->first();
        if ($grant) {
            $roles = self::selected($grant);
            if (!in_array($tenant, self::PILOTS, true) || !$roles
                || $roles !== array_values(array_intersect(self::MODULES, $roles))
                || (in_array('erp_admin', $roles, true) && !self::manager($tenant, $account))) return null;
        }
        return $grant && self::subject($account)===$grant->subject ? $grant : null;
    }

    public static function change(int $tenant, int $actor, int $account, string $profile, int $version, ?array $modules = null): void
    {
        $db=self::db();
        $db->transaction(function () use ($db,$tenant,$actor,$account,$profile,$version,$modules) {
            $db->table('clubora.tenants')->where('id',$tenant)->lockForUpdate()->first();
            abort_unless(in_array($tenant, self::PILOTS, true)
                && self::manager($tenant,$actor) && in_array($profile,self::ROLES,true),403);
            ErpModuleLicense::require($tenant);
            $member=$db->table('clubora.tenant_accounts as m')->join('clubora.accounts as a','a.id','=','m.account_id')
                ->where('m.tenant_id',$tenant)->where('m.account_id',$account)->where('a.api_only',false)
                ->lockForUpdate()->first(['m.id','m.role','a.active']);
            abort_unless($member,404);
            $extra = [];
            if ($modules !== null) {
                abort_unless(!array_diff($modules, self::MODULES), 403);
                abort_if(in_array('erp_admin', $modules, true) && $member->role !== 'admin', 403);
                $modules = array_values(array_intersect(self::MODULES, $modules));
                // Preserve the existing single Keycloak client mapping. ERP reads the exact set.
                $profile = !$modules ? 'none' : (in_array('admin', $modules, true) ? 'admin'
                    : (in_array('bookkeeper', $modules, true) ? 'bookkeeper' : 'office'));
                $extra = ['module_roles' => $modules ? implode(',', $modules) : null];
            }
            $key=['tenant_id'=>$tenant,'account_id'=>$account];
            $old=$db->table('clubora.erp_access')->where($key)->lockForUpdate()->first();
            abort_unless((int)($old->version ?? 0)===$version,409,trans('erp_access.stale'));
            $subject=self::subject($account);
            if ($profile!=='none') {
                abort_unless($subject && $member->active && (!$old || $old->subject===$subject),409,trans('erp_access.unlinked'));
            } else {
                if (!$old) return;
                $subject=$old->subject;
            }
            if ($modules === null && isset($old->module_roles)) {
                abort_if($profile !== 'none',409);
                $extra = ['module_roles'=>null];
            }
            if ($old && ($modules === null || self::selected($old)===$modules) && $old->profile===$profile && (int)$old->membership_id===(int)$member->id) return;
            $db->table('clubora.erp_access')->updateOrInsert($key,$extra+[
                'membership_id'=>$member->id,'subject'=>$subject,'profile'=>$profile,'version'=>$version+1,
                'erp_state'=>'pending','kc_state'=>'pending','updated_at'=>now(),
            ]);
            $db->table('clubora.erp_access_history')->insert($key+['actor_id'=>$actor,
                'before_role'=>$old->module_roles ?? $old->profile ?? 'none','after_role'=>$extra['module_roles'] ?? $profile,'version'=>$version+1,'created_at'=>now()]);
        });
    }

    public static function snapshot(int $tenant, bool $requireActiveClient = false): array
    {
        $rows=[];
        foreach (self::db()->table('clubora.erp_access')->where('tenant_id',$tenant)->get() as $row) {
            $grant = self::grant($tenant, (int)$row->account_id);
            // Use a single version for roles, subject and account. Ignore concurrent changes.
            if ($grant && ((int)$grant->version !== (int)$row->version || $grant->subject !== $row->subject)) continue;
            if ($requireActiveClient && $grant?->kc_state !== 'active') $grant = null;
            $profile = $grant?->profile ?? 'none';
            $rows[]=['account'=>(int)$row->account_id,'subject'=>$row->subject,'profile'=>$profile,
                'roles'=>$profile==='none' ? [] : self::selected($row),
                'version'=>(int)$row->version,'state'=>$row->erp_state];
        }
        return $rows;
    }
}
