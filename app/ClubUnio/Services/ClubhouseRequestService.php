<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Events\ClubhouseRequestChanged;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ClubhouseRequestService
{
    public const STATUSES = ['submitted', 'processing', 'needs_information', 'confirmed', 'rejected', 'cancelled'];

    public function query(Tenant $tenant)
    {
        return DB::connection('clubunio')->table('clubora.clubhouse_requests')->where('tenant_id', $tenant->id);
    }

    public function statuses(Tenant $tenant): array
    {
        $rows = DB::connection('clubunio')->table('clubora.clubhouse_request_statuses')->where('tenant_id', $tenant->id)->orderBy('sort_order')->get();

        return $rows->map(fn ($row) => ['code' => $row->code, 'label_key' => $row->label_key,
            'color' => $row->color, 'sort_order' => (int) $row->sort_order])->all();
    }

    private function initialize(Tenant $tenant): void
    {
        $colors = ['info', 'primary', 'warning', 'success', 'danger', 'gray'];
        foreach (self::STATUSES as $index => $code) {
            DB::connection('clubunio')->table('clubora.clubhouse_request_statuses')->insertOrIgnore(['tenant_id' => $tenant->id,
                'code' => $code, 'label_key' => 'clubhouse_requests.status_'.$code, 'color' => $colors[$index], 'sort_order' => ($index + 1) * 10]);
        }
    }

    public function publicAllowed(Tenant $tenant): bool
    {
        return app(ClubhouseReservationService::class)->publicAllowed($tenant);
    }

    public function publicResources(Tenant $tenant): array
    {
        return app(ClubhouseReservationService::class)->publicResources($tenant);
    }

    public function create(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->createRecord($actor, $tenant, $input);
    }

    /** Public adapters must additionally enforce domain, session nonce, CSRF and rate limits. */
    public function createPublic(Tenant $tenant, array $input): array
    {
        return $this->createRecord(null, $tenant, $input);
    }

    private function createRecord(?Account $actor, Tenant $tenant, array $input): array
    {
        $data = Validator::make($input, ['request_key' => 'required|uuid', 'kind' => 'required|in:inquiry,reservation',
            'resource_id' => 'nullable|required_if:kind,reservation|integer|min:1',
            'starts_at' => ['nullable', 'required_if:kind,reservation', 'required_with:ends_at', 'date', 'regex:/T.*(?:Z|[+-]\d{2}:\d{2})$/'],
            'ends_at' => ['nullable', 'required_if:kind,reservation', 'required_with:starts_at', 'date', 'after:starts_at', 'regex:/T.*(?:Z|[+-]\d{2}:\d{2})$/'],
            'people' => 'required|integer|min:1|max:10000', 'subject' => 'required|string|max:160',
            'message' => 'required|string|max:10000', 'contact_name' => 'required|string|max:160',
            'contact_email' => 'required|email:rfc|max:254', 'contact_phone' => 'nullable|string|max:80',
            'special_opening_requested' => 'sometimes|boolean'])->validate();
        $data['request_key'] = strtolower($data['request_key']);
        $data['resource_id'] = empty($data['resource_id']) ? null : (int) $data['resource_id'];
        $data['people'] = (int) $data['people'];
        $data['starts_at'] = empty($data['starts_at']) ? null : Time::parse($data['starts_at'])->utc()->toIso8601String();
        $data['ends_at'] = empty($data['ends_at']) ? null : Time::parse($data['ends_at'])->utc()->toIso8601String();
        if ($data['starts_at'] !== null && $data['ends_at'] !== null && $data['ends_at'] <= $data['starts_at']) {
            app(ClubhouseReservationService::class)->invalid('ends_at', 'outside_window');
        }
        $data['contact_phone'] = $data['contact_phone'] ?? null;
        $data['special_opening_requested'] = (bool) ($data['special_opening_requested'] ?? false);
        ksort($data);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data, $hash) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $access = app(ClubhouseReservationAccess::class);
            if ($actor) {
                abort_unless($access->capabilities($actor, $tenant)['request_create'], 403);
            } else {
                abort_unless($this->publicAllowed($tenant), 404);
            }
            $old = $this->query($tenant)->where('request_key', $data['request_key'])->first();
            if ($old) {
                abort_unless($old->source === ($actor ? 'member' : 'public')
                    && ($actor ? (int) $old->owner_account_id === (int) $actor->id : $old->owner_account_id === null)
                    && hash_equals($old->payload_hash, $hash), 409, trans('clubhouse_requests.idempotency_conflict'));

                return $actor ? $this->show($actor, $tenant, (int) $old->id) : $this->publicReceipt($old);
            }
            $planner = app(ClubhouseReservationService::class);
            $settings = $planner->settings($tenant);
            $start = $data['starts_at'] ? Time::parse($data['starts_at']) : null;
            $end = $data['ends_at'] ? Time::parse($data['ends_at']) : null;
            if ($start && ($start < Time::now('UTC') || $start > Time::now('UTC')->addDays($settings['horizon_days'])
                || $start->diffInHours($end) > $settings['max_duration_hours'])) {
                $planner->invalid('starts_at', 'outside_window');
            }
            $resource = $data['resource_id'] ? $planner->table($tenant, 'resources')->where('id', $data['resource_id'])->lockForUpdate()->firstOrFail() : null;
            if ($data['people'] > $settings['max_people'] || ($resource && (! $resource->active || ! $resource->requestable || $data['people'] > $resource->capacity))) {
                $planner->invalid('resource_id', 'unavailable');
            }
            if ($data['special_opening_requested'] && ! $settings['allow_special_opening_requests']) {
                $planner->invalid('special_opening_requested', 'special_disabled');
            }
            if ($resource && $start && ! $planner->open($tenant, $start, $end) && ! $data['special_opening_requested']) {
                $planner->invalid('starts_at', 'closed');
            }
            if ($resource && $start && $planner->table($tenant, 'blocks')->where('resource_id', $resource->id)->where('active', true)
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
                $planner->invalid('starts_at', 'blocked');
            }
            // A service-level ceiling supplements adapter throttles without leaking anonymous records.
            if (! $actor && $this->query($tenant)->where('source', 'public')
                ->where('created_at', '>=', Time::now('UTC')->subDay()->toIso8601String())->count() >= 100) {
                abort(429, trans('clubhouse_requests.public_limit'));
            }
            $this->initialize($tenant);
            $id = $this->query($tenant)->insertGetId($data + ['tenant_id' => $tenant->id, 'owner_account_id' => $actor?->id,
                'source' => $actor ? 'member' : 'public', 'payload_hash' => $hash, 'status' => 'submitted',
                'revision' => 1, 'created_at' => Time::now('UTC')->toIso8601String(), 'updated_at' => Time::now('UTC')->toIso8601String()]);
            $row = $this->query($tenant)->where('id', $id)->firstOrFail();
            $this->journal($actor, $tenant, $row, 'created', null, ['status' => 'submitted']);

            return $actor ? $this->show($actor, $tenant, (int) $id) : $this->publicReceipt($row);
        });
    }

    private function publicReceipt(object $row): array
    {
        return ['id' => (int) $row->id, 'request_key' => $row->request_key, 'status' => $row->status, 'revision' => (int) $row->revision];
    }

    private function visible(Account $actor, Tenant $tenant)
    {
        $access = app(ClubhouseReservationAccess::class);
        $access->enter($actor, $tenant);
        $query = $this->query($tenant);
        if (! $access->allows($actor, $tenant, 'view')) {
            $query->where('owner_account_id', $actor->id);
        }

        return $query;
    }

    public function listing(Account $actor, Tenant $tenant, array $filters = []): array
    {
        $data = $this->validateFilters($filters);
        $query = $this->filtered($actor, $tenant, $data);
        $page = (int) ($data['page'] ?? 1);
        $rows = $query->orderByDesc('id')->offset(($page - 1) * 25)->limit(26)->get();
        $context = $this->readContext($actor, $tenant);

        return ['items' => $rows->take(25)->map(fn ($row) => $this->record($actor, $tenant, $row, $context))->all(),
            'pagination' => ['has_more' => $rows->count() > 25, 'page' => $page],
            'capabilities' => app(ClubhouseReservationAccess::class)->capabilities($actor, $tenant)];
    }

    private function validateFilters(array $filters): array
    {
        return Validator::make($filters, ['scope' => 'sometimes|in:own,all', 'status' => 'nullable|in:'.implode(',', self::STATUSES),
            'kind' => 'nullable|in:inquiry,reservation', 'resource_id' => 'nullable|integer|min:1',
            'assigned' => 'sometimes|in:all,mine,unassigned', 'search' => 'nullable|string|max:100',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'page' => 'sometimes|integer|min:1|max:10000'])->validate();
    }

    private function filtered(Account $actor, Tenant $tenant, array $data)
    {
        $query = $this->visible($actor, $tenant);
        if (($data['scope'] ?? 'own') === 'all') {
            app(ClubhouseReservationAccess::class)->authorize($actor, $tenant, 'view');
        } else {
            $query->where('owner_account_id', $actor->id);
        }
        foreach (['status', 'kind', 'resource_id'] as $key) {
            if (! empty($data[$key])) {
                $query->where($key, $data[$key]);
            }
        }
        if (($data['assigned'] ?? 'all') === 'mine') {
            $query->where('assigned_account_id', $actor->id);
        } elseif (($data['assigned'] ?? 'all') === 'unassigned') {
            $query->whereNull('assigned_account_id');
        }
        if (! empty($data['search'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $data['search']).'%';
            $query->where(fn ($q) => $q->where('subject', 'like', $term)->orWhere('contact_name', 'like', $term)->orWhere('contact_email', 'like', $term));
        }
        $zone = app(ClubhouseHours::class)->timezone($tenant);
        if (! empty($data['from'])) {
            $query->where('ends_at', '>', Time::parse($data['from'], $zone)->utc()->toIso8601String());
        }
        if (! empty($data['to'])) {
            $query->where('starts_at', '<', Time::parse($data['to'], $zone)->addDay()->utc()->toIso8601String());
        }

        return $query;
    }

    public function calendar(Account $actor, Tenant $tenant, string $from, string $to, array $filters = []): array
    {
        Validator::make(compact('from', 'to'), ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'])->validate();
        abort_if(Time::parse($from)->diffInDays(Time::parse($to)) > 42, 422);
        $data = $this->validateFilters(array_replace($filters, compact('from', 'to')));
        $rows = $this->filtered($actor, $tenant, $data)->orderBy('starts_at')->limit(501)->get();
        abort_if($rows->count() > 500, 422, trans('clubhouse_requests.narrow_calendar'));
        $zone = app(ClubhouseHours::class)->timezone($tenant);
        $days = app(PlanningCalendarTimeline::class)->days(Time::parse($from, $zone), Time::parse($to, $zone)->addDay(), $rows, collect());
        $context = $this->readContext($actor, $tenant);

        return array_map(fn ($day) => ['date' => $day['date'],
            'items' => $day['events']->map(fn ($row) => $this->record($actor, $tenant, $row, $context))->values()->all()], $days);
    }

    public function show(Account $actor, Tenant $tenant, int $id): array
    {
        $row = $this->visible($actor, $tenant)->where('id', $id)->firstOrFail();
        $resource = $row->resource_id ? app(ClubhouseReservationService::class)->table($tenant, 'resources')->where('id', $row->resource_id)->firstOrFail() : null;
        $history = DB::connection('clubunio')->table('clubora.clubhouse_request_events')->where('tenant_id', $tenant->id)
            ->where('request_id', $id)->orderBy('id')->get(['id', 'operation', 'revision', 'actor_id', 'reply', 'created_at']);

        return $this->record($actor, $tenant, $row) + ['history' => $history->map(fn ($event) => (array) $event)->all(),
            'conflicts' => $resource && $row->starts_at ? app(ClubhouseReservationService::class)->availability($tenant, $resource,
                Time::parse($row->starts_at), Time::parse($row->ends_at), $row->people, $id) : null];
    }

    public function allowedOperations(Account $actor, Tenant $tenant, object $row): array
    {
        return $this->operations($actor, $row, $this->readContext($actor, $tenant));
    }

    private function readContext(Account $actor, Tenant $tenant): array
    {
        $access = app(ClubhouseReservationAccess::class);
        $rights = [];
        foreach (['view', 'update', 'approve', 'cancel'] as $function) {
            $rights[$function] = $access->allows($actor, $tenant, $function);
        }
        $planner = app(ClubhouseReservationService::class);

        return ['rights' => $rights, 'member' => $access->member($actor, $tenant),
            'resources' => $planner->table($tenant, 'resources')->get()->mapWithKeys(fn ($row) => [$row->id => $planner->resource($row)])->all(),
            'statuses' => collect($this->statuses($tenant))->keyBy('code')->all()];
    }

    private function operations(Account $actor, object $row, array $context): array
    {
        if (request()->attributes->has('clubunio_impersonation') || in_array($row->status, ['rejected', 'cancelled'], true)) {
            return [];
        }
        $own = (int) $row->owner_account_id === (int) $actor->id && $context['member'];
        $view = $context['rights']['view'];
        $update = $view && $context['rights']['update'];
        $approve = $view && $context['rights']['approve'];
        $operations = [];
        if ($update && (int) $row->assigned_account_id !== (int) $actor->id) {
            $operations[] = 'claim';
        }
        if ($own || $update || $approve) {
            $operations[] = 'reply';
        }
        if (! in_array($row->status, ['confirmed'], true)) {
            if ($update || $approve) {
                $operations[] = 'request_information';
            }
            if ($approve) {
                $operations[] = 'confirm';
                $operations[] = 'reject';
            }
        }
        if ($own || ($view && $context['rights']['cancel'])) {
            $operations[] = 'cancel';
        }

        return $operations;
    }

    private function record(Account $actor, Tenant $tenant, object $row, ?array $context = null): array
    {
        $context ??= $this->readContext($actor, $tenant);
        $record = (array) $row;
        unset($record['payload_hash'], $record['request_key']);
        foreach (['id', 'tenant_id', 'people', 'revision'] as $key) {
            $record[$key] = (int) $record[$key];
        }
        foreach (['resource_id', 'owner_account_id', 'assigned_account_id'] as $key) {
            $record[$key] = $record[$key] === null ? null : (int) $record[$key];
        }
        foreach (['special_opening_requested', 'special_opening_approved'] as $key) {
            $record[$key] = (bool) $record[$key];
        }
        foreach (['starts_at', 'ends_at', 'created_at', 'updated_at'] as $key) {
            $record[$key] = $record[$key] === null ? null : Time::parse($record[$key])->toIso8601String();
        }
        $record['resource_name'] = $context['resources'][$row->resource_id]['name'] ?? null;
        $record['status_label_key'] = $context['statuses'][$row->status]['label_key'] ?? 'clubhouse_requests.status_'.$row->status;
        $record['status_color'] = $context['statuses'][$row->status]['color'] ?? 'gray';
        $record['allowed_operations'] = $this->operations($actor, $row, $context);

        return $record;
    }

    public function action(Account $actor, Tenant $tenant, int $id, string $operation, array $input): array
    {
        abort_unless(in_array($operation, ['claim', 'reply', 'request_information', 'confirm', 'reject', 'cancel'], true), 404);
        $data = Validator::make($input, ['revision' => 'required|integer|min:1',
            'reply' => (in_array($operation, ['reply', 'request_information', 'reject'], true) ? 'required' : 'nullable').'|string|max:10000',
            'approve_special_opening' => 'sometimes|boolean', 'special_opening_reason' => 'nullable|string|max:500'])->validate();

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $operation, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $row = $this->visible($actor, $tenant)->where('id', $id)->lockForUpdate()->firstOrFail();
            $planner = app(ClubhouseReservationService::class);
            $planner->revision($row, (int) $data['revision']);
            abort_unless(in_array($operation, $this->allowedOperations($actor, $tenant, $row), true), 403);
            $resource = $row->resource_id ? $planner->table($tenant, 'resources')->where('id', $row->resource_id)->lockForUpdate()->firstOrFail() : null;
            $values = ['revision' => $row->revision + 1, 'updated_at' => Time::now('UTC')->toIso8601String()];
            if ($operation === 'claim') {
                $values['assigned_account_id'] = $actor->id;
                if ($row->status === 'submitted') {
                    $values['status'] = 'processing';
                }
            } elseif ($operation === 'confirm') {
                if ($row->kind === 'reservation') {
                $start = Time::parse($row->starts_at);
                $end = Time::parse($row->ends_at);
                if ($start < Time::now('UTC')) {
                    $planner->invalid('starts_at', 'outside_window');
                }
                $availability = $planner->availability($tenant, $resource, $start, $end, $row->people, $id);
                if (! $resource->active || $availability['blocked']) {
                    $planner->invalid('resource_id', 'blocked');
                }
                if ($row->kind === 'reservation' && ! $availability['capacity_available']) {
                    $planner->invalid('people', 'capacity_conflict');
                }
                if (! $availability['open']) {
                    if (! $row->special_opening_requested || ! $planner->settings($tenant)['allow_special_opening_requests']
                        || empty($data['approve_special_opening']) || empty(trim($data['special_opening_reason'] ?? ''))) {
                        $planner->invalid('approve_special_opening', 'special_approval_required');
                    }
                    $values['special_opening_approved'] = true;
                    $values['special_opening_reason'] = $data['special_opening_reason'];
                }
                }
                $values['status'] = 'confirmed';
            } elseif ($operation === 'reject') {
                $values['status'] = 'rejected';
            } elseif ($operation === 'cancel') {
                $values['status'] = 'cancelled';
            } elseif ($operation === 'request_information') {
                $values['status'] = 'needs_information';
            } elseif ($operation === 'reply' && $row->status === 'needs_information' && (int) $row->owner_account_id === (int) $actor->id) {
                $values['status'] = 'submitted';
            }
            $this->query($tenant)->where('id', $id)->update($values);
            $new = $this->query($tenant)->where('id', $id)->firstOrFail();
            $this->journal($actor, $tenant, $new, $operation, $data['reply'] ?? null,
                ['before_status' => $row->status, 'after_status' => $new->status,
                    'assigned_account_id' => $new->assigned_account_id,
                    'special_opening_approved' => (bool) $new->special_opening_approved,
                    'special_opening_reason' => $new->special_opening_reason]);

            return $this->show($actor, $tenant, $id);
        });
    }

    private function journal(?Account $actor, Tenant $tenant, object $row, string $operation, ?string $reply, array $data): void
    {
        $db = DB::connection('clubunio');
        $eventId = $db->table('clubora.clubhouse_request_events')->insertGetId(['tenant_id' => $tenant->id,
            'request_id' => $row->id, 'actor_id' => $actor?->id, 'operation' => $operation,
            'revision' => $row->revision, 'reply' => $reply, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => Time::now('UTC')->toIso8601String()]);
        app(ClubhouseRequestNotifications::class)->recordInTransaction((int) $tenant->id, (int) $row->id, $operation, $actor?->id, (int) $eventId);
        $db->afterCommit(fn () => event(new ClubhouseRequestChanged((int) $tenant->id, (int) $row->id, $operation, $actor?->id)));
    }
}
