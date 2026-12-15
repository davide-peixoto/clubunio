<?php

namespace App\ClubUnio\Resources\MemberResource\Pages;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Resources\BexioMemberContactAction;
use App\ClubUnio\Resources\Concerns\HasModuleOverview;
use App\ClubUnio\Resources\ErpNextMemberAction;
use App\ClubUnio\Resources\ErpNextRepresentativeAddressAction;
use App\ClubUnio\Resources\FormMutation;
use App\ClubUnio\Resources\MemberResource;
use App\ClubUnio\Services\MemberService;
use App\ClubUnio\Services\MemberTimeline;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use App\ClubUnio\Resources\DossierViewRecord;
use Filament\Schemas\Components\Component;

class ViewMember extends DossierViewRecord
{
    use HasModuleOverview;

    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->display_name;
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): string
    {
        return __('Stammdaten');
    }

    public function getRelationManagersContentComponent(): Component
    {
        return parent::getRelationManagersContentComponent()
            ->extraAttributes(['class' => 'cu-dossier-relations']);
    }

    protected function getHeaderActions(): array
    {
        return [\App\ClubUnio\Resources\SfvMemberAction::make(), Action::make('timeline')->label(trans('workspace.timeline'))->icon('heroicon-o-clock')->slideOver()->modalSubmitAction(false)->modalCancelActionLabel(trans('workspace.close'))
            ->modalContent(fn () => view('clubunio.members.timeline', ['timeline' => app(MemberTimeline::class)->entries(Filament::auth()->user(), Filament::getTenant(), $this->getRecord()->id)])), BexioMemberContactAction::make(), ErpNextMemberAction::make(), ErpNextRepresentativeAddressAction::make(), EditAction::make()->label('Bearbeiten')->slideOver()
            ->mutateRecordDataUsing(fn (array $data, Member $record) => array_merge($data, ['_version' => MemberService::version($record)]))
            ->using(fn (Member $record, array $data, $livewire) => FormMutation::run($livewire, fn () => app(MemberService::class)->update(Filament::auth()->user(), Filament::getTenant(), $record->id, $data)))
            ->after(function (): void {
                $this->getRecord()->refresh();
            })];
    }
}
