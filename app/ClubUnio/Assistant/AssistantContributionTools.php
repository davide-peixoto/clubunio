<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ContributionBatchService;

/** Domain calculations stay in the existing contribution services. */
class AssistantContributionTools
{
    public function audit(Account $actor, Tenant $tenant, int $seasonId, int $after): array
    {
        $page = app(ContributionBatchService::class)->preview($actor, $tenant, $seasonId, $after);
        $counts = array_fill_keys(['existing', 'exception', 'exempt', 'missing'], 0);
        $rows = [];
        foreach ($page['rows'] as $row) {
            $state = self::classification($row);
            $counts[$state]++;
            // Deliberate allowlist: never forward raw member/calculation snapshots to AI.
            $rows[] = [
                'id' => (int) $row['member_id'], 'label' => $row['member'],
                'status_label' => trans('assistant_billing.state.'.$state), 'state' => $state,
                'season_id' => $seasonId, 'invoice_id' => $row['existing_invoice_id'] ?? null,
                'net_cents' => $row['net_cents'] ?? null,
                'amount' => isset($row['net_cents']) ? $row['net_cents'] / 100 : null, 'currency' => 'CHF',
                'summary' => $row['error'] ?? (! empty($row['creation_blocker'])
                    ? trans('admission_contributions.errors.'.$row['creation_blocker']) : null),
            ];
        }

        return ['title' => trans('assistant_billing.audit'), 'summary' => trans('assistant_billing.coverage'),
            'rows' => $rows, 'returned' => count($rows), 'total' => null,
            'has_more' => $page['next'] !== null, 'next_after' => $page['next'],
            'counts' => $counts, 'coverage' => ['scope' => 'active_season_players', 'season_id' => $seasonId,
                'after' => $after, 'complete' => $after === 0 && $page['next'] === null,
                'counts_scope' => 'page', 'bexio_verified' => false]];
    }

    public static function classification(array $row): string
    {
        if (! empty($row['error']) || ! empty($row['creation_blocker'])) {
            return 'exception';
        }
        if (! empty($row['existing_invoice_id'])) {
            return 'existing';
        }
        if (! isset($row['net_cents']) || ! is_int($row['net_cents']) || $row['net_cents'] < 0) {
            return 'exception';
        }

        return $row['net_cents'] === 0 ? 'exempt' : 'missing';
    }
}
