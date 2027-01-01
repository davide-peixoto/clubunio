<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

final class ProductLicenses
{
    public function snapshot(array $modules): array
    {
        $db = DB::connection('clubunio');
        $schema = $db->getSchemaBuilder();
        $contracts = $schema->hasTable('clubora.platform_subscriptions');
        $usage = $schema->hasTable('clubora.members') && $schema->hasTable('clubora.member_statuses');
        $counts = $usage ? app(MemberAccessService::class)->currentMembers()
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id') : [];
        $query = $db->table('clubora.tenants as t')->select('t.id', 't.name')->orderBy('t.name');
        foreach (['license_plan', 'erp_module_enabled'] as $column) {
            if ($schema->hasColumn('clubora.tenants', $column)) $query->addSelect('t.'.$column);
        }
        if ($contracts) {
            $query->leftJoin('clubora.platform_subscriptions as s', 's.tenant_id', '=', 't.id')
                ->addSelect('s.status', 's.terms', 's.starts_on', 's.renews_on', 's.cancellation_on');
        }
        $today = now('Europe/Zurich')->toDateString();
        $plans = config('clubunio-licenses');
        // Only explicit contractual identifiers, never infer permissions from a package.
        $mapping = ['members'=>2, 'teams'=>10];
        $clubs = $licensed = [];
        foreach ($query->get() as $row) {
            $terms = json_decode($row->terms ?? '{}', true);
            $invalid = !is_array($terms) || !is_array($terms['modules'] ?? [])
                || !is_string($terms['package'] ?? '') || !is_scalar($terms['member_limit'] ?? 0);
            if ($invalid) $terms = [];
            $codes = $invalid ? [] : array_unique(array_filter($terms['modules'] ?? [], 'is_string'));
            $ids = $other = [];
            foreach ($codes as $code) {
                $number = $mapping[$code] ?? null;
                if (isset($modules[$number])) $ids[$number] = $modules[$number]['title'];
                else $other[] = $code;
            }
            $state = $row->status ?? 'none';
            $current = in_array($state, ['active', 'cancelled'], true) && $row->starts_on <= $today
                && (!$row->cancellation_on || $row->cancellation_on >= $today);
            if ($current) {
                foreach ($ids as $id => $title) $licensed[$id] = ($licensed[$id] ?? 0) + 1;
            }
            $plan = $row->license_plan ?? 'unassigned';
            $limit = $plans[$plan] ?? null;
            $members = $usage ? (int) ($counts[$row->id] ?? 0) : null;
            $agreement = $terms['member_limit'] ?? null;
            $over = $members !== null && (($limit !== null && $members > $limit)
                || ($current && is_numeric($agreement) && $members > $agreement));
            $clubs[] = compact('ids','other','state','current','plan','limit','members','agreement','over','invalid')
                + ['id'=>$row->id, 'name'=>$row->name, 'erp'=>$row->erp_module_enabled ?? null,
                    'renewal'=>$row->renews_on ?? null, 'end'=>$row->cancellation_on ?? null,
                    'start'=>$row->starts_on ?? null, 'package'=>$terms['package'] ?? null];
        }

        return compact('clubs','contracts','plans','licensed','mapping');
    }
}
