<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Services\AccountingBalances;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ClubFinanceOverview;
use App\ClubUnio\Services\ModulePermissionService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;

final class ClubFinance extends Page
{
    protected string $view = 'clubunio.pages.club-finance';

    protected static ?string $slug = 'club-finance';

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();
        $actor = Filament::auth()->user();

        return ErpNextSites::enabled() && AccountingBalances::enabled() && $tenant
            && app(ErpNextSites::class)->role($actor, $tenant) !== null
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'view');
    }

    public static function getNavigationLabel(): string
    {
        return trans('club_finance.title');
    }

    public function getTitle(): string
    {
        return trans('club_finance.title');
    }

    protected function getHeaderActions(): array
    {
        $tenant = Filament::getTenant();

        return [
            Action::make('erpnext')
                ->label(trans('erpnext_members.open_site'))
                ->extraAttributes(['rel' => 'noopener'])
                ->visible(fn () => $tenant && AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT
                    && app(ErpNextSites::class)->activeSite((int) $tenant->id) !== null)
                ->url(fn () => route('clubunio.erpnext-site.open', $tenant->slug), shouldOpenInNewTab: true),
        ];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return ['summary' => app(ClubFinanceOverview::class)->forClub(Filament::auth()->user(), Filament::getTenant())];
    }
}
