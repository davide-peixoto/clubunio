<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Invoice;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** Presentation archive only: never mutate source-owned active flags or accounting records. */
class LegacyInvoiceArchive
{
    public function archivedIds(): Builder
    {
        $model = new Invoice;
        $table = $model->getTable();
        $schema = substr($table, 0, strrpos($table, '.'));

        return Invoice::withoutGlobalScopes()->select($table.'.id')
            ->where($table.'.legacy_id', '>', 0)
            ->where(fn ($q) => $q->whereNull($table.'.bexio_invoice_id')->orWhere($table.'.bexio_invoice_id', ''))
            ->whereHas('season', fn ($q) => $q->whereColumn('tenant_id', $table.'.tenant_id')
                ->whereNotNull('ends_on')->where('ends_on', '<', now('Europe/Zurich')->toDateString()))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($schema.'.bexio_invoice_imports as archive_source')
                ->whereColumn('archive_source.invoice_id', $table.'.id')->whereColumn('archive_source.tenant_id', $table.'.tenant_id'));
    }

    public function apply(Builder $query, bool $includeArchived = false): Builder
    {
        return $includeArchived ? $query : $query->whereNotIn($query->getModel()->qualifyColumn('id'), $this->archivedIds());
    }

    public function filter(): Filter
    {
        // A custom field avoids Filter's isActive=false short circuit: hiding is the default.
        return Filter::make('legacy_archive')->label(trans('invoice_archive.show'))
            ->schema([Toggle::make('include')->label(trans('invoice_archive.show'))->default(false)
                ->helperText(trans('invoice_archive.description'))])
            ->query(fn (Builder $query, array $data) => $this->apply($query, (bool) ($data['include'] ?? false)))
            ->indicateUsing(fn (array $state) => ($state['include'] ?? false) ? trans('invoice_archive.show') : null);
    }
}
