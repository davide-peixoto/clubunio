<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

final class PlatformOwnerDashboard
{
    public function snapshot(int $days = 7): array
    {
        $db = DB::connection('clubunio');
        $schema = $db->getSchemaBuilder();
        $since = now()->subDays($days);
        $result = ['as_of' => now()->toIso8601String(), 'days' => $days,
            'tenants' => $db->table('clubora.tenants')->count(),
            'members' => null, 'sync_errors' => null, 'tickets_open' => null, 'tickets_waiting' => null,
            'api' => null, 'ai' => [], 'attention' => [], 'billing' => [], 'onboarding' => null];
        if ($schema->hasTable('clubora.platform_onboarding')) {
            $result['onboarding'] = $db->table('clubora.platform_onboarding')->count();
        }
        if ($schema->hasTable('clubora.platform_subscriptions') && $schema->hasTable('clubora.platform_billing_previews')) {
            $result['billing'] = app(PlatformSubscriptions::class)->metrics();
        }
        if ($schema->hasTable('clubora.members')) {
            $result['members'] = app(MemberAccessService::class)->currentMembers()->count();
        }
        if ($schema->hasTable('clubora.sync_work_events') && $schema->hasTable('clubora.sync_work_items')) {
            $result['sync_errors'] = $db->table('clubora.sync_work_events')->where('event', 'attention')
                ->where('created_at', '>=', $since)->count();
            $result['attention'] = $db->table('clubora.sync_work_items as w')
                ->join('clubora.tenants as t', 't.id', '=', 'w.tenant_id')
                ->join('clubora.sync_work_events as e', 'e.work_item_id', '=', 'w.id')
                ->where('e.event', 'attention')->where('e.created_at', '>=', $since)
                ->select('t.id','t.name')->selectRaw('count(*) as total')->groupBy('t.id','t.name')
                ->orderByDesc('total')->limit(10)->get()->all();
        }
        if ($schema->hasTable('clubora.support_tickets')) {
            $tickets = $db->table('clubora.support_tickets')->where('audience','platform');
            $result['tickets_open'] = (clone $tickets)->where('status','open')->count();
            $result['tickets_waiting'] = (clone $tickets)->where('status','waiting')->count();
        }
        if ($schema->hasTable('clubora.api_audit')) {
            $requests = $db->table('clubora.api_audit')->where('created_at','>=',$since)->whereNotNull('status');
            $total = (clone $requests)->count();
            $errors = (clone $requests)->where('status','>=',500)->count();
            $sample = (clone $requests)->whereNotNull('duration_ms')->where('duration_ms','>=',0)
                ->orderByDesc('id')->limit(10000)->pluck('duration_ms')->map(fn ($v) => (int) $v)->all();
            $result['api'] = ['requests' => $total, 'errors' => $errors,
                'error_percent' => $total ? round(100 * $errors / $total, 2) : null,
                'p95_ms' => self::percentile95($sample), 'sample_count' => count($sample)];
        }
        if ($schema->hasTable('clubora.tenant_ai_usage')) {
            $result['ai'] = $db->table('clubora.tenant_ai_usage as u')->join('clubora.tenants as t','t.id','=','u.tenant_id')
                ->where('u.created_at','>=',$since)->select('t.id','t.name')
                ->selectRaw('sum(coalesce(u.actual_microusd, 0)) as estimated_microusd')
                ->selectRaw("sum(case when u.actual_microusd is null then u.reserved_microusd else 0 end) as reserved_microusd")
                ->groupBy('t.id','t.name')->orderByDesc('estimated_microusd')->limit(30)->get()->all();
        }
        return $result;
    }

    public static function percentile95(array $values): ?int
    {
        if (!$values) return null;
        sort($values, SORT_NUMERIC);
        return $values[(int) ceil(count($values) * .95) - 1];
    }
}
