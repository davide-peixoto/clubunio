<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Services\ClubhouseReservationAccess;
use Filament\Facades\Filament;
use Filament\Pages\Page;

final class ClubhouseRequests extends Page
{
    protected string $view = 'clubunio.clubhouse.requests-page';

    protected static ?string $slug = 'clubhouse-requests';

    public function mount(): void
    {
        $parameters = ['tab' => 'requests'];
        if (request()->has('request')) {
            $parameters['request'] = request()->query('request');
        }
        $this->redirect(Clubhouse::getUrl($parameters));
    }

    public static function getNavigationLabel(): string
    {
        return trans('clubhouse_requests.title');
    }

    public function getTitle(): string
    {
        return trans('clubhouse_requests.title');
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-calendar-days';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('clubhouse_requests.navigation_group');
    }

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();
        $tenant = Filament::getTenant();
        if (! $actor || ! $tenant) {
            return false;
        }
        $caps = app(ClubhouseReservationAccess::class)->capabilities($actor, $tenant);

        return $caps['request_manage'] || $caps['request_create'];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }
}
