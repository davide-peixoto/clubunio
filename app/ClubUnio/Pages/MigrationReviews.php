<?php
namespace App\ClubUnio\Pages;

use App\ClubUnio\Services\MigrationReviewList;
use Filament\Facades\Filament;
use Livewire\Attributes\Url;

final class MigrationReviews extends WorkspacePage
{
    protected string $view='clubunio.workspace.migration-reviews';
    protected static ?string $slug='migration-reviews';
    #[Url] public string $kind='members';
    #[Url] public string $state='open';
    #[Url] public string $search='';
    #[Url] public string $reason='';
    #[Url] public int $reviewPage=1;
    public static function getNavigationLabel(): string{return trans('migration_review.title');}
    public function getTitle(): string{return static::getNavigationLabel();}
    public static function getNavigationIcon(): string{return 'heroicon-o-clipboard-document-check';}
    public static function canAccess(): bool
    {
        $service=app(MigrationReviewList::class);$actor=Filament::auth()->user();$tenant=Filament::getTenant();
        return parent::canAccess()&&($service->allowed($actor,$tenant,'members')||$service->allowed($actor,$tenant,'registrations'));
    }
    public function updated($property): void {if(in_array($property,['kind','state','search','reason'],true))$this->reviewPage=1;if(in_array($property,['kind','state'],true))$this->reason='';if($property==='kind')$this->state='open';}
    protected function getViewData(): array
    {
        [$actor,$tenant]=$this->workspaceContext();$service=app(MigrationReviewList::class);
        $kinds=array_values(array_filter(['members','registrations'],fn($kind)=>$service->allowed($actor,$tenant,$kind)));
        if(!in_array($this->kind,$kinds,true))$this->kind=$kinds[0];
        $report=$service->report($actor,$tenant,$this->kind,$this->state,$this->search,$this->reason,$this->reviewPage);
        $this->reviewPage=$report['page'];return compact('report','kinds','tenant');
    }
}
