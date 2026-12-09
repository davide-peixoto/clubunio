<?php

namespace App\ClubUnio\Resources;

use Filament\Actions\Action;
use Filament\Actions\Enums\ActionStatus;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/** One successful-action refresh policy for detail pages and embedded dossiers. */
abstract class DossierViewRecord extends ViewRecord
{
    protected function afterActionCalled(Action $action): void
    {
        if ($action->getStatus() === ActionStatus::Success && $this->record instanceof Model && $this->record->exists) {
            $this->refreshDisplayedRecord();
        }
        parent::afterActionCalled($action);
    }

    protected function refreshDisplayedRecord(): void
    {
        $record = $this->getRecord();
        // Keep the existing instance referenced by schemas, but repeat the scoped
        // resource query: a plain refresh() would lose withSum/withCount projections.
        $fresh = static::getResource()::getEloquentQuery()->whereKey($record->getKey())->firstOrFail();
        $record->setRawAttributes($fresh->getAttributes(), sync: true);
        $record->setRelations($fresh->getRelations());
        $this->authorizeAccess();
        if (! $this->hasInfolist()) $this->fillForm();
    }

    #[On('dossier-record-updated')]
    public function refreshDossierRecord(string $model, int $id): void
    {
        $record = $this->getRecord();
        if ($record::class !== $model || (int) $record->getKey() !== $id) return;
        $this->authorizeAccess();
        $this->refreshDisplayedRecord();
    }
}
