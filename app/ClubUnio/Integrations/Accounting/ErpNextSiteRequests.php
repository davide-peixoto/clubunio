<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ErpNextSiteRequests
{
    public static function enabled(): bool
    {
        return ErpNextSites::enabled() && config('clubunio-erpnext.enabled') === true
            && config('clubunio-erpnext-sites.provisioning_enabled') === true;
    }

    public function validateInput(mixed $request, string $name): ?array
    {
        if ($request === null) {
            return null;
        }
        abort_unless(self::enabled(), 422);
        $validated = Validator::make(['erpnext' => $request], [
            'erpnext' => 'array:enabled,company_abbr,language,fiscal_year_start,fiscal_year_end,street,house_number,postal_code,city',
            'erpnext.enabled' => 'nullable|boolean',
        ])->validate()['erpnext'];
        if (empty($validated['enabled'])) {
            return null;
        }
        $clean = 'regex:/\A[^\x00-\x1f\x7f]+\z/Du';
        $fields = ['company_abbr', 'language', 'fiscal_year_start', 'fiscal_year_end', 'street', 'house_number', 'postal_code', 'city'];
        $data = Validator::make(['erpnext' => $request, 'name' => $name], [
            'name' => ['required', 'string', 'max:100', $clean],
            'erpnext.company_abbr' => ['required', 'string', 'regex:/\A[A-Z]{2,5}\z/D'],
            'erpnext.language' => 'required|in:de,en',
            'erpnext.fiscal_year_start' => 'required|date_format:Y-m-d',
            'erpnext.fiscal_year_end' => 'required|date_format:Y-m-d|after:erpnext.fiscal_year_start',
            'erpnext.street' => ['required', 'string', 'max:70', $clean],
            'erpnext.house_number' => ['required', 'string', 'max:16', $clean],
            'erpnext.postal_code' => ['required', 'string', 'regex:/\A[1-9][0-9]{3}\z/D'],
            'erpnext.city' => ['required', 'string', 'max:35', $clean],
        ], [], array_combine(
            array_map(fn ($field) => "erpnext.$field", $fields),
            array_map(fn ($field) => trans("erpnext_provisioning.$field"), $fields),
        ))->validate()['erpnext'];
        if (CarbonImmutable::parse($data['fiscal_year_start'])->diffInDays($data['fiscal_year_end']) > 366) {
            throw ValidationException::withMessages(['erpnext.fiscal_year_end' => trans('erpnext_provisioning.fiscal_year_length')]);
        }
        $data = array_map('trim', array_intersect_key($data, array_flip($fields)));
        $address = array_intersect_key($data, array_flip(['street', 'house_number', 'postal_code', 'city']));

        return array_diff_key($data, $address) + ['address' => $address];
    }

    public function enqueue(Tenant $tenant, Account $admin, Account $requester, array $data): void
    {
        abort_unless(self::enabled() && AccountingProvider::current($tenant) === AccountingProvider::NONE, 409);
        $id = (string) Str::uuid();
        $this->query()->insert([
            'id' => $id, 'tenant_id' => $tenant->id, 'admin_id' => $admin->id,
            'payload' => json_encode([
                'requested_by' => (int) $requester->id,
                'request' => [
                    'environment' => 'dev', 'site_uuid' => $id, 'template_version' => 'ch-club-v1',
                    'legal_name' => $tenant->name, 'tax_profile' => 'non_vat',
                ] + $data,
            ], JSON_THROW_ON_ERROR),
            'state' => 'queued', 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function claim(?int $tenantId): ?object
    {
        return DB::connection('clubunio')->transaction(function () use ($tenantId): ?object {
            $row = $this->query()->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
                ->where(fn ($query) => $query
                    ->where(fn ($pending) => $pending->where('state', 'queued')->where('available_at', '<=', now()))
                    ->orWhere(fn ($expired) => $expired->where('state', 'running')->where('lease_until', '<=', now())))
                ->orderBy('available_at')->orderBy('id')->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            $row->lease_token = (string) Str::uuid();
            $row->attempts++;
            $this->query()->where('id', $row->id)->update([
                'state' => 'running', 'attempts' => $row->attempts, 'lease_token' => $row->lease_token,
                'lease_until' => now()->addMinutes(40), 'failure_code' => null, 'updated_at' => now(),
            ]);

            return $row;
        });
    }

    public function finish(object $row, ?string $failure): bool
    {
        return $this->query()->where(['id' => $row->id, 'lease_token' => $row->lease_token, 'state' => 'running'])
            ->update([
                'state' => $failure === null ? 'complete' : 'queued', 'failure_code' => $failure,
                'available_at' => now()->addMinutes(min(60, 5 * $row->attempts)),
                'lease_until' => null, 'lease_token' => null, 'updated_at' => now(),
            ]) === 1;
    }

    private function query(): Builder
    {
        return DB::connection('clubunio')->table('clubora.erpnext_site_requests');
    }
}
