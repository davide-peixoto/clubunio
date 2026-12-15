<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingBalances;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\DashboardService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** An additional mobile-only restriction, never a replacement for authorization. */
final class MobileSeasonScope
{
    public function enabled(): bool
    {
        return request()->attributes->get('mobile.season_scope') === true;
    }

    public function current(Tenant $tenant): ?object
    {
        $key = 'mobile.current_season.'.$tenant->id.'.'.now('Europe/Zurich')->toDateString();
        $request = request();
        if (! $request->attributes->has($key)) {
            $settings = DB::connection('clubunio')->table('clubora.tenant_settings')->where('tenant_id', $tenant->id)
                ->where('area', 'general')->where('key', 'SaisonID')->limit(2)->pluck('encrypted_value');
            $value = '';
            if ($settings->count() === 1 && is_string($settings->sole())) {
                try {
                    $value = trim(Crypt::decryptString($settings->sole()));
                } catch (DecryptException) { /* Invalid configuration stays closed. */
                }
            }
            $season = null;
            if (preg_match('/^[1-9][0-9]{0,17}$/D', $value)) {
                $rows = DB::connection('clubunio')->table('clubora.seasons')->where('tenant_id', $tenant->id)
                    ->where(fn ($q) => $q->where('legacy_id', $value)->orWhere(fn ($q) => $q->whereNull('legacy_id')->where('id', $value)))
                    ->limit(2)->get(['id', 'legacy_id', 'name', 'active', 'starts_on', 'ends_on']);
                // Imported iniParameter values refer to legacy IDs, not coincidental native IDs.
                $legacy = $rows->where('legacy_id', $value);
                $season = $legacy->count() === 1 ? $legacy->first() : ($legacy->isEmpty() && $rows->count() === 1 ? $rows->first() : null);
                if (! $season?->active) {
                    $season = null;
                }
            }
            $request->attributes->set($key, $season);
        }

        return $request->attributes->get($key);
    }

    public function teams($query, Tenant $tenant, string $column = 'season_id')
    {
        $season = $this->current($tenant);

        return $season ? $query->where($column, $season->id) : $query->whereRaw('1=0');
    }

    public function finance($query, Tenant $tenant, string $column = 'season_id')
    {
        return $this->enabled() ? $this->teams($query, $tenant, $column) : $query;
    }

    public function invoices($query, Tenant $tenant, bool $history = false)
    {
        if ($history || ! $this->enabled()) {
            return $query;
        }

        $season = $this->current($tenant);
        // Reuse finance's outstanding definition without projecting balances or loading IDs.
        $open = app(DashboardService::class)->scopeOpenInvoices(
            Invoice::withoutGlobalScopes()->where('active', true), $tenant,
        )->select('clubora.invoices.id');
        $site = AccountingBalances::enabled() && ErpNextSites::enabled()
            && AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT
            ? app(ErpNextSites::class)->activeSite((int) $tenant->id)
            : null;

        return $query->where(function ($q) use ($season, $open, $site, $tenant) {
            if ($season) {
                $q->where('season_id', $season->id);
            }
            if ($site) {
                $confirmed = ErpNextInvoiceTransferService::query($tenant)->where('origin', $site->origin)
                    ->whereNotNull('remote_id')->whereNotNull('balance_observed_at')->where('status_sync_failed', false)
                    ->whereColumn('state', 'balance_state')->whereIn('balance_state', ['open', 'part_paid', 'paid', 'credited', 'part_credited'])
                    ->whereColumn('balance_remaining_cents', '<=', 'total_cents')
                    ->where('balance_remaining_cents', '>=', 0)->select('invoice_id');
                $unpaid = (clone $confirmed)->whereIn('balance_state', ['open', 'part_paid', 'part_credited'])->where('balance_remaining_cents', '>', 0);
                $q->orWhere(fn ($native) => $native->whereNull('bexio_invoice_id')->whereNull('legacy_id')
                    ->whereIn('clubora.invoices.id', $unpaid));
                $q->orWhere(fn ($previous) => $previous->whereIn('clubora.invoices.id', $open)
                    ->where(fn ($available) => $available->whereNotNull('bexio_invoice_id')->orWhereNotNull('legacy_id')
                        ->orWhereNotIn('clubora.invoices.id', $confirmed)));

                return;
            }
            $q->orWhereIn('clubora.invoices.id', $open);
        });
    }

    public function table($query, Tenant $tenant, string $table)
    {
        if (! $this->enabled()) {
            return $query;
        }
        if ($table === 'team_seasons') {
            return $this->teams($query, $tenant);
        }
        if (in_array($table, ['team_events', 'team_players', 'team_staff', 'technical_leads', 'training_slots'], true)) {
            $teams = DB::connection('clubunio')->table('clubora.team_seasons')->where('tenant_id', $tenant->id)->where('active', true);

            return $query->whereIn('team_season_id', $this->teams($teams, $tenant)->select('id'));
        }
        if ($table === 'team_absences') {
            $season = $this->current($tenant);

            return $season?->starts_on && $season?->ends_on ? $query->where('starts_on', '<=', $season->ends_on)->where('ends_on', '>=', $season->starts_on) : $query->whereRaw('1=0');
        }

        return $query;
    }
}
