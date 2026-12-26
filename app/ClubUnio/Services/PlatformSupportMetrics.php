<?php

namespace App\ClubUnio\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Only for the authenticated platform dashboard. No writes or CRM/ticket bodies. */
final class PlatformSupportMetrics
{
    private const LIMIT = 100;
    private const STATES = [
        'Open' => 'open', 'Hold' => 'waiting', 'Replied' => 'waiting',
        'Resolved' => 'closed', 'Closed' => 'closed',
    ];
    private const ISSUE_FIELDS = [
        'name', 'customer', 'custom_clubunio_owner_reference', 'custom_clubunio_tenant_reference',
        'priority', 'issue_type', 'status', '_assign', 'creation', 'sla_resolution_date',
    ];

    public function __construct(private readonly OwnerErpNextClient $client) {}

    public function dashboard(): array
    {
        $calendar = config('clubunio-support-metrics') ?? require config_path('clubunio-support-metrics.php');
        $hours = new SupportBusinessHours($calendar);
        $now = CarbonImmutable::now($calendar['timezone']);
        $tickets = DB::connection('clubunio')->table('clubora.support_tickets as t')
            ->join('clubora.tenants as tenant', 'tenant.id', '=', 't.tenant_id')
            ->where('t.audience', 'platform')
            ->orderByRaw("CASE WHEN t.status = 'closed' THEN 1 ELSE 0 END")
            ->orderByDesc('t.created_at')->orderBy('t.id')
            ->limit(self::LIMIT + 1)->get([
                't.id', 't.tenant_id', 'tenant.name as club', 't.subject', 't.created_at', 't.status', 't.assignee_id',
            ]);
        $truncated = $tickets->count() > self::LIMIT;
        $tickets = $tickets->take(self::LIMIT)->keyBy('id');
        $links = $this->links($tickets);
        $issues = $this->issues($links);
        $rows = [];
        foreach ($tickets as $ticket) {
            $link = $links->get($ticket->id);
            $issue = $issues[$ticket->id] ?? [];
            $erpStatus = $issue['status'] ?? null;
            $status = self::STATES[$erpStatus] ?? $ticket->status;
            $priority = $issue['priority'] ?? null;
            if (!is_string($priority) || !isset($calendar['targets'][$priority])) {
                $priority = null;
            }
            $type = $issue['issue_type'] ?? null;
            $assigned = $ticket->assignee_id !== null || $link === null
                ? $ticket->assignee_id !== null : $this->assigned($issue);
            $created = CarbonImmutable::parse($ticket->created_at)->setTimezone($calendar['timezone']);
            // Only the immutable, club-visible reply import makes an ERP answer available in ClubUnio.
            $reply = $link?->first_import ? CarbonImmutable::parse($link->first_import)->setTimezone($calendar['timezone']) : null;
            if ($reply && ($reply < $created || $reply > $now)) {
                $reply = null;
            }
            $due = $priority ? $hours->deadline($created, $calendar['targets'][$priority]) : null;
            $sla = match (true) {
                !$due => 'unknown',
                $reply !== null => $reply <= $due ? 'met' : 'missed',
                $status === 'closed' => 'unanswered',
                $now > $due => 'overdue',
                default => 'pending',
            };
            $resolved = $status === 'closed' ? $this->providerDate($issue['sla_resolution_date'] ?? null) : null;
            $sent = $this->providerDate($issue['creation'] ?? null);
            $rows[] = [
                'id' => $ticket->id, 'tenant_id' => (int) $ticket->tenant_id, 'club' => $ticket->club,
                'subject' => $ticket->subject, 'status' => $status, 'erp_status' => $erpStatus,
                'priority' => $priority, 'issue_type' => in_array($type, $calendar['issue_types'], true) ? $type : null,
                'assigned' => $assigned, 'created_at' => $created, 'due_at' => $due, 'responded_at' => $reply,
                'sla' => $sla, 'response_minutes' => $reply ? $hours->minutes($created, $reply) : null,
                'resolution_minutes' => $resolved && $resolved <= $now ? $hours->minutes($created, $resolved) : null,
                'transfer_minutes' => $sent && $sent >= $created && $sent <= $now ? (int) $created->diffInMinutes($sent) : null,
            ];
        }

        return $this->summary($rows) + ['targets' => $calendar['targets'], 'truncated' => $truncated];
    }

    private function links(Collection $tickets): Collection
    {
        $db = DB::connection('clubunio');
        if ($tickets->isEmpty() || !$db->getSchemaBuilder()->hasTable('clubora.support_erpnext_links')) {
            return collect();
        }

        return $db->table('clubora.support_erpnext_links as link')
            ->whereIn('link.ticket_id', $tickets->keys()->all())
            ->leftJoin('clubora.platform_erpnext_customers as customer', 'customer.tenant_id', '=', 'link.tenant_id')
            ->select(['link.ticket_id', 'link.tenant_id', 'link.issue_id', 'link.origin', 'link.reference',
                'link.customer_id', 'customer.status as customer_status', 'customer.customer_id as linked_customer',
                'customer.reference as customer_reference', 'customer.origin as customer_origin'])
            ->selectSub($db->table('clubora.support_erpnext_replies as reply')
                ->whereColumn('reply.ticket_id', 'link.ticket_id')->whereColumn('reply.origin', 'link.origin')
                ->whereRaw("lower(substr(trim(reply.body), 1, 5)) <> '[ack]'")
                ->selectRaw('MIN(reply.imported_at)'), 'first_import')
            ->get()->filter(fn ($row) => (int) $row->tenant_id === (int) $tickets[$row->ticket_id]->tenant_id)
            ->keyBy('ticket_id');
    }

    /** A single bounded list request, revalidating site, namespace, ticket and tenant on both sides. */
    private function issues(Collection $links): array
    {
        if ($links->isEmpty() || !$this->client->enabled()) {
            return [];
        }
        try {
            $origin = $this->client->origin();
            $valid = $links->filter(fn ($link) => $link->origin === $origin && $link->customer_origin === $origin
                && $link->customer_status === 'linked' && $link->customer_id === $link->linked_customer
                && is_string($link->issue_id) && $link->issue_id !== '' && mb_strlen($link->issue_id) <= 140
                && $link->reference === $this->client->reference('ticket', $link->ticket_id)
                && $link->customer_reference === $this->client->reference('tenant', $link->tenant_id))
                ->keyBy('issue_id');
            if ($valid->isEmpty()) {
                return [];
            }
            $issues = $this->client->find('Issue', [['name', 'in', $valid->pluck('issue_id')->all()]], self::ISSUE_FIELDS);
        } catch (\RuntimeException | \JsonException) {
            return [];
        }
        $result = [];
        foreach ($issues as $row) {
            if (!is_array($row) || !is_string($row['name'] ?? null)) {
                continue;
            }
            if (($row['status'] ?? null) === 'On Hold') {
                $row['status'] = 'Hold';
            }
            $link = $valid->get($row['name']);
            if (!$link || $row['name'] !== $link->issue_id || ($row['customer'] ?? null) !== $link->customer_id
                || ($row['custom_clubunio_owner_reference'] ?? null) !== $link->reference
                || ($row['custom_clubunio_tenant_reference'] ?? null) !== $link->customer_reference
                || !is_string($row['status'] ?? null) || !isset(self::STATES[$row['status']])) {
                continue;
            }
            if (isset($result[$link->ticket_id])) {
                return [];
            }
            $result[$link->ticket_id] = $row;
        }

        return $result;
    }

    private function assigned(array $issue): ?bool
    {
        if (!array_key_exists('_assign', $issue)) {
            return null;
        }
        if ($issue['_assign'] === null || $issue['_assign'] === '') {
            return false;
        }
        $values = is_string($issue['_assign']) ? json_decode($issue['_assign'], false, 8) : null;
        if (!is_array($values)) {
            return null;
        }
        foreach ($values as $value) {
            if (!is_string($value) || trim($value) === '') {
                return null;
            }
        }

        return $values !== [];
    }

    private function providerDate(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D', $value)) {
            return null;
        }
        $parsed = date_parse($value);
        if ($parsed['warning_count'] || $parsed['error_count']) {
            return null;
        }

        return CarbonImmutable::parse($value, config('clubunio-owner-erpnext.timezone'));
    }

    private function summary(array $rows): array
    {
        $counts = array_fill_keys([
            'total', 'active', 'open', 'critical', 'overdue', 'unassigned', 'awaiting_club', 'on_hold',
            'closed', 'feature_requests', 'unknown_priority', 'unknown_assignment', 'unknown_status', 'met', 'missed',
        ], 0);
        $types = $clubs = [];
        foreach ($rows as $row) {
            $active = $row['status'] !== 'closed';
            $counts['total']++;
            $counts[$active ? 'active' : 'closed']++;
            $counts['open'] += (int) ($row['status'] === 'open');
            $counts['critical'] += (int) ($active && $row['priority'] === 'CU-P1');
            $counts['unassigned'] += (int) ($active && $row['assigned'] === false);
            $counts['awaiting_club'] += (int) ($row['erp_status'] === 'Replied');
            $counts['on_hold'] += (int) ($row['erp_status'] === 'Hold');
            $counts['feature_requests'] += (int) ($active && $row['issue_type'] === 'CU-S11-FEATURE');
            $counts['unknown_priority'] += (int) ($row['priority'] === null);
            $counts['unknown_assignment'] += (int) ($row['assigned'] === null);
            $counts['unknown_status'] += (int) ($row['erp_status'] === null);
            if (in_array($row['sla'], ['overdue', 'met', 'missed'], true)) {
                $counts[$row['sla']]++;
            }
            $type = $row['issue_type'];
            if ($type !== null) {
                $types[$type] = ($types[$type] ?? 0) + 1;
            }
            $tenant = $row['tenant_id'];
            // No time ledger is connected. Elapsed time is not labor.
            $clubs[$tenant] ??= ['club' => $row['club'], 'total' => 0, 'active' => 0, 'effort_minutes' => null];
            $clubs[$tenant]['total']++;
            $clubs[$tenant]['active'] += (int) $active;
        }

        arsort($types);
        usort($clubs, static fn ($a, $b) => $b['total'] <=> $a['total'] ?: $a['club'] <=> $b['club']);
        $order = static fn ($row) => [
            $row['status'] === 'closed', $row['sla'] !== 'overdue', $row['responded_at'] !== null,
            $row['due_at']?->getTimestamp() ?? PHP_INT_MAX, $row['created_at'], $row['id'],
        ];
        usort($rows, static fn ($a, $b) => $order($a) <=> $order($b));

        $summary = compact('rows', 'counts', 'types', 'clubs');
        foreach (['response_minutes', 'resolution_minutes', 'transfer_minutes'] as $metric) {
            $values = array_filter(array_column($rows, $metric), 'is_int');
            $summary['avg_'.$metric] = $values ? (int) round(array_sum($values) / count($values)) : null;
        }
        $summary['partial'] = $counts['unknown_status'] + $counts['unknown_priority'] + $counts['unknown_assignment'] > 0;

        return $summary;
    }
}
