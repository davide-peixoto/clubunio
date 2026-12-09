<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ClubhouseReservationService
{
    public function table(Tenant $tenant, string $name)
    {
        abort_unless(in_array($name, ['resources', 'blocks', 'settings'], true), 500);

        return DB::connection('clubunio')->table('clubora.clubhouse_reservation_'.$name)->where('tenant_id', $tenant->id);
    }

    public function settings(Tenant $tenant): array
    {
        $row = $this->table($tenant, 'settings')->first();

        return ['requests_public_enabled' => (bool) ($row->requests_public_enabled ?? false),
            'allow_special_opening_requests' => (bool) ($row->allow_special_opening_requests ?? false),
            'max_people' => (int) ($row->max_people ?? 500), 'max_duration_hours' => (int) ($row->max_duration_hours ?? 24),
            'horizon_days' => (int) ($row->horizon_days ?? 365), 'revision' => (int) ($row->revision ?? 0),
            'timezone' => app(ClubhouseHours::class)->timezone($tenant)];
    }

    public function publicAllowed(Tenant $tenant): bool
    {
        return $tenant->fresh() !== null && $this->settings($tenant)['requests_public_enabled']
            && (bool) DB::connection('clubunio')->table('clubora.clubhouse_settings')->where('tenant_id', $tenant->id)->value('public_enabled');
    }

    public function resource(object $row): array
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'de';
        $name = $row->{'name_'.$locale} ?: $row->name_de;

        return ['id' => (int) $row->id, 'name' => $name, 'name_de' => $row->name_de, 'name_en' => $row->name_en,
            'translation_fallback' => $locale === 'en' && ! $row->name_en,
            'capacity' => (int) $row->capacity, 'exclusive' => (bool) $row->exclusive,
            'active' => (bool) $row->active, 'requestable' => (bool) $row->requestable, 'revision' => (int) $row->revision];
    }

    public function resources(Account $actor, Tenant $tenant): array
    {
        app(ClubhouseReservationAccess::class)->enter($actor, $tenant);
        $admin = app(ClubhouseAccess::class)->administrator($actor, $tenant);
        $query = $this->table($tenant, 'resources');
        if (! $admin) {
            $query->where('active', true)->where('requestable', true);
        }

        return ['resources' => $query->orderBy('id')->get()->map(fn ($row) => $this->resource($row))->all(),
            'settings' => $this->settings($tenant), 'resource_admin' => $admin,
            'capabilities' => app(ClubhouseReservationAccess::class)->capabilities($actor, $tenant),
            'statuses' => app(ClubhouseRequestService::class)->statuses($tenant)];
    }

    public function publicResources(Tenant $tenant): array
    {
        abort_unless($this->publicAllowed($tenant), 404);

        return ['resources' => $this->table($tenant, 'resources')->where('active', true)->where('requestable', true)
            ->orderBy('id')->get()->map(fn ($row) => $this->resource($row))->all(), 'settings' => $this->settings($tenant)];
    }

    public function revision(?object $row, int $revision): void
    {
        abort_if((int) ($row->revision ?? 0) !== $revision, 409, trans('clubhouse_requests.conflict'));
    }

    public function saveSettings(Account $actor, Tenant $tenant, array $input): array
    {
        $data = Validator::make($input, ['revision' => 'required|integer|min:0',
            'requests_public_enabled' => 'required|boolean', 'allow_special_opening_requests' => 'required|boolean',
            'max_people' => 'required|integer|min:1|max:10000', 'max_duration_hours' => 'required|integer|min:1|max:168',
            'horizon_days' => 'required|integer|min:1|max:730'])->validate();

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ClubhouseReservationAccess::class)->administrator($actor, $tenant);
            $old = $this->table($tenant, 'settings')->lockForUpdate()->first();
            $this->revision($old, $data['revision']);
            $data['revision']++;
            if ($old) {
                $this->table($tenant, 'settings')->update($data);
            } else {
                $this->table($tenant, 'settings')->insert($data + ['tenant_id' => $tenant->id]);
            }
            $this->audit($actor, $tenant, 'settings_saved', ['before' => $old, 'after' => $data]);

            return $this->settings($tenant);
        });
    }

    public function saveResource(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'name_de' => 'required|string|max:160',
            'name_en' => 'nullable|string|max:160', 'capacity' => 'required|integer|min:1|max:10000',
            'exclusive' => 'required|boolean', 'active' => 'required|boolean', 'requestable' => 'required|boolean'])->validate();

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ClubhouseReservationAccess::class)->administrator($actor, $tenant);
            $old = $id ? $this->table($tenant, 'resources')->where('id', $id)->lockForUpdate()->firstOrFail() : null;
            $this->revision($old, $data['revision']);
            // Do not invalidate existing future commitments by changing their capacity model.
            if ($old && ((int) $old->capacity !== (int) $data['capacity'] || (bool) $old->exclusive !== (bool) $data['exclusive'] || ! $data['active'])
                && app(ClubhouseRequestService::class)->query($tenant)->where('resource_id', $id)->where('kind', 'reservation')
                    ->where('status', 'confirmed')->where('ends_at', '>', Time::now('UTC')->toIso8601String())->exists()) {
                $this->invalid('capacity', 'committed');
            }
            $data['revision']++;
            $data['name_en'] = $data['name_en'] ?? null;
            if ($old) {
                $this->table($tenant, 'resources')->where('id', $id)->update($data);
            } else {
                $id = $this->table($tenant, 'resources')->insertGetId($data + ['tenant_id' => $tenant->id]);
            }
            $this->audit($actor, $tenant, 'resource_saved', ['id' => $id, 'before' => $old, 'after' => $data]);

            return $this->resource($this->table($tenant, 'resources')->where('id', $id)->firstOrFail());
        });
    }

    public function saveBlock(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'resource_id' => 'required|integer|min:1',
            'starts_at' => ['required', 'date', 'regex:/T.*(?:Z|[+-]\d{2}:\d{2})$/'],
            'ends_at' => ['required', 'date', 'after:starts_at', 'regex:/T.*(?:Z|[+-]\d{2}:\d{2})$/'],
            'reason' => 'required|string|max:500', 'active' => 'required|boolean'])->validate();
        $data['starts_at'] = Time::parse($data['starts_at'])->utc()->toIso8601String();
        $data['ends_at'] = Time::parse($data['ends_at'])->utc()->toIso8601String();

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ClubhouseReservationAccess::class)->administrator($actor, $tenant);
            $this->table($tenant, 'resources')->where('id', $data['resource_id'])->lockForUpdate()->firstOrFail();
            $old = $id ? $this->table($tenant, 'blocks')->where('id', $id)->lockForUpdate()->firstOrFail() : null;
            $this->revision($old, $data['revision']);
            if ($data['active'] && app(ClubhouseRequestService::class)->query($tenant)->where('resource_id', $data['resource_id'])
                ->where('kind', 'reservation')->where('status', 'confirmed')
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
                $this->invalid('starts_at', 'committed');
            }
            $data['revision']++;
            if ($old) {
                $this->table($tenant, 'blocks')->where('id', $id)->update($data);
            } else {
                $id = $this->table($tenant, 'blocks')->insertGetId($data + ['tenant_id' => $tenant->id]);
            }
            $this->audit($actor, $tenant, 'block_saved', ['id' => $id, 'before' => $old, 'after' => $data]);

            return (array) $this->table($tenant, 'blocks')->where('id', $id)->firstOrFail();
        });
    }

    public function open(Tenant $tenant, Time $start, Time $end): bool
    {
        $hours = app(ClubhouseHours::class);
        $zone = $hours->timezone($tenant);
        $cursor = $start;
        foreach ($hours->calendar($tenant, $start->tz($zone)->toDateString(), $end->tz($zone)->toDateString()) as $day) {
            foreach ($day['intervals'] as $slot) {
                $a = Time::parse($slot['start']);
                $b = Time::parse($slot['end']);
                if ($a <= $cursor && $b > $cursor) {
                    $cursor = $b;
                }
                if ($cursor >= $end) {
                    return true;
                }
            }
        }

        return false;
    }

    public function availability(Tenant $tenant, object $resource, Time $start, Time $end, int $people, ?int $except = null): array
    {
        $blocked = $this->table($tenant, 'blocks')->where('resource_id', $resource->id)->where('active', true)
            ->where('starts_at', '<', $end->utc()->toIso8601String())->where('ends_at', '>', $start->utc()->toIso8601String())->exists();
        $rows = app(ClubhouseRequestService::class)->query($tenant)->where('resource_id', $resource->id)
            ->where('status', 'confirmed')->where('kind', 'reservation')
            ->when($except, fn ($q) => $q->where('id', '<>', $except))
            ->where('starts_at', '<', $end->utc()->toIso8601String())->where('ends_at', '>', $start->utc()->toIso8601String())->get();
        $events = [];
        foreach ($rows as $row) {
            $events[] = [max($start->getTimestamp(), Time::parse($row->starts_at)->getTimestamp()), (int) $row->people];
            $events[] = [min($end->getTimestamp(), Time::parse($row->ends_at)->getTimestamp()), -(int) $row->people];
        }
        usort($events, fn ($a, $b) => ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]));
        $used = $peak = 0;
        foreach ($events as [, $delta]) {
            $used += $delta;
            $peak = max($peak, $used);
        }

        return ['open' => $this->open($tenant, $start, $end), 'blocked' => $blocked,
            'capacity_available' => (bool) $resource->active && $people <= $resource->capacity
                && (! $resource->exclusive || $rows->isEmpty()) && $peak + $people <= $resource->capacity];
    }

    public function invalid(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => trans('clubhouse_requests.'.$key)]);
    }

    private function audit(Account $actor, Tenant $tenant, string $operation, array $data): void
    {
        DB::connection('clubunio')->table('clubora.clubhouse_request_events')->insert(['tenant_id' => $tenant->id,
            'actor_id' => $actor->id, 'operation' => $operation, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => Time::now('UTC')->toIso8601String()]);
    }
}
