<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Services\MaterialInventoryAccess;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MaterialInventory extends Page
{
    protected string $view = 'clubunio.material-inventory.page';

    protected static ?string $slug = 'material-inventory';

    public static function getNavigationLabel(): string
    {
        return trans('material_inventory_ui.title');
    }

    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-archive-box';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('material_inventory_ui.group');
    }

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user()?->fresh();
        $tenant = Filament::getTenant();
        if (! $actor?->active || $actor->api_only || ! $tenant) {
            return false;
        }
        try {
            return app(MaterialInventoryAccess::class)->canEnter($actor, $tenant);
        } catch (HttpExceptionInterface $exception) {
            if (in_array($exception->getStatusCode(), [403, 404], true)) {
                return false;
            }
            throw $exception;
        }
    }
}
