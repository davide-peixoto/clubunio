<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PlatformOperations
{
    public const KINDS = ['availability','backup','restore','certificate','release','queue','storage','cost'];

    public function ready(): bool
    {
        return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.platform_operation_records');
    }

    public function record(Account $actor, array $input): void
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($this->ready(), 503);
        $data = Validator::make($input, [
            'tenant_id' => ['nullable','integer',Rule::exists('clubunio.clubora.tenants','id')],
            'environment' => ['required',Rule::in(['dev','stage','prod'])],
            'kind' => ['required',Rule::in(self::KINDS)],
            'status' => ['required',Rule::in(['ok','attention','failed','unknown'])],
            'title' => 'required|string|max:160', 'evidence' => 'required|string|min:10|max:4000',
            'observed_at' => 'required|date|before_or_equal:now',
            'valid_until' => 'required|date|after:observed_at',
            'amount_minor' => 'required_if:kind,cost|nullable|integer|min:0|max:100000000000',
            'currency' => ['required_if:kind,cost','nullable',Rule::in(['CHF','EUR','USD'])],
            'period_month' => 'required_if:kind,cost|nullable|date_format:Y-m-01',
        ])->validate();
        if ($data['kind'] !== 'cost') {
            $data['amount_minor'] = $data['currency'] = $data['period_month'] = null;
        }
        $data['observed_at'] = \Illuminate\Support\Carbon::parse($data['observed_at'], 'UTC')->utc();
        $data['valid_until'] = \Illuminate\Support\Carbon::parse($data['valid_until'], 'UTC')->utc();
        DB::connection('clubunio')->transaction(function () use ($actor, $data) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            $id = DB::connection('clubunio')->table('clubora.platform_operation_records')->insertGetId([
                ...$data, 'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $data['tenant_id'] ?? null,
                'action' => 'operations.record', 'details' => json_encode(['record_id' => $id,
                    'environment' => $data['environment'], 'kind' => $data['kind']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
    }

    public function records(string $environment, ?int $tenant = null): array
    {
        if (!$this->ready()) return [];
        return DB::connection('clubunio')->table('clubora.platform_operation_records as r')
            ->leftJoin('clubora.tenants as t', 't.id', '=', 'r.tenant_id')
            ->where('r.environment', $environment)
            ->when($tenant !== null, fn ($q) => $q->where('r.tenant_id', $tenant))
            ->orderByDesc('r.id')->limit(100)->get(['r.*','t.name as tenant_name'])->map(function ($row) {
                $row->effective_status = \Illuminate\Support\Carbon::parse($row->valid_until)->isPast() ? 'stale' : $row->status;
                return $row;
            })->all();
    }

    public function costs(string $environment, ?int $tenant = null): array
    {
        if (!$this->ready()) return [];
        return DB::connection('clubunio')->table('clubora.platform_operation_records')
            ->where('environment', $environment)->where('kind', 'cost')
            ->when($tenant !== null, fn ($q) => $q->where('tenant_id', $tenant))
            ->where('period_month', now()->startOfMonth()->toDateString())
            ->selectRaw('currency, sum(amount_minor) as total_minor')->groupBy('currency')->get()->all();
    }
}
