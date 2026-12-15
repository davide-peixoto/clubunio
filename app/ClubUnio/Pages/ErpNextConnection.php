<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Services\ErpNextConfiguration;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ErpNextConnection extends Page
{
    protected string $view = 'clubunio.erpnext-connection';

    protected static ?string $slug = 'integrations/erpnext';

    protected static bool $shouldRegisterNavigation = false;

    public function getTitle(): string
    {
        return $this->text('title');
    }

    public static function canAccess(): bool
    {
        return ErpNextConfiguration::canManage(Filament::auth()->user(), Filament::getTenant());
    }

    protected function getHeaderActions(): array
    {
        $fields = ['company', 'company_address', 'territory', 'customer_group', 'item_code', 'income_account'];
        $expenseFields = ['supplier_group', 'expense_item_code', 'expense_account'];
        $mappingFields = ['output_tax_account', 'article_mappings', 'tax_mappings'];

        return [
            Action::make('openManagedErpNext')
                ->label(trans('erpnext_members.open_site'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->extraAttributes(['rel' => 'noopener'])
                ->visible(function (): bool {
                    $tenant = Filament::getTenant();
                    $sites = app(\App\ClubUnio\Integrations\Accounting\ErpNextSites::class);

                    return $tenant && $sites->role(Filament::auth()->user(), $tenant) !== null
                        && $sites->activeSite((int) $tenant->id) !== null;
                })
                ->url(fn () => route('clubunio.erpnext-site.open', Filament::getTenant()->slug), shouldOpenInNewTab: true),
            Action::make('configure')
                ->label($this->text('configure'))
                ->schema([
                    ...array_map(fn ($key) => TextInput::make($key)->label($this->text("fields.$key"))->required()->maxLength(140), $fields),
                    ...array_map(fn ($key) => TextInput::make($key)->label($this->text("fields.$key"))->maxLength(140), $expenseFields),
                    TextInput::make('due_days')->label($this->text('fields.due_days'))->integer()->required()->minValue(0)->maxValue(365),
                    TextInput::make('api_key')->label($this->text('fields.api_key'))->required()->maxLength(128),
                    TextInput::make('api_secret')->label($this->text('fields.api_secret'))->password()->maxLength(128),
                    TextInput::make('output_tax_account')->label($this->text('fields.output_tax_account'))->maxLength(140),
                    Repeater::make('article_mappings')->label($this->text('fields.article_mappings'))->defaultItems(0)->maxItems(100)
                        ->schema([
                            TextInput::make('source_id')->label($this->text('fields.source_id'))->maxLength(20),
                            TextInput::make('item_code')->label($this->text('fields.item_code'))->required()->maxLength(140),
                            TextInput::make('income_account')->label($this->text('fields.income_account'))->required()->maxLength(140),
                        ]),
                    Repeater::make('tax_mappings')->label($this->text('fields.tax_mappings'))->defaultItems(0)->maxItems(40)
                        ->schema([
                            TextInput::make('source_code')->label($this->text('fields.source_code'))->required()->maxLength(64),
                            Select::make('type')->label($this->text('fields.tax_treatment'))->required()
                                ->options(['sales_tax' => $this->text('fields.sales_tax'), 'not_taxable_turnover' => $this->text('fields.not_taxable_turnover')]),
                            TextInput::make('rate_basis_points')->label($this->text('fields.rate_basis_points'))->required()->integer()->minValue(0)->maxValue(10000),
                            TextInput::make('template')->label($this->text('fields.tax_template'))->required()->maxLength(140),
                            DatePicker::make('valid_from')->label($this->text('fields.valid_from'))->required(),
                            DatePicker::make('valid_until')->label($this->text('fields.valid_until'))->required(),
                        ]),
                ])
                ->fillForm(function () use ($fields, $expenseFields, $mappingFields) {
                    abort_unless(static::canAccess(), 403);

                    return Arr::only(app(ErpNextConfiguration::class)->connection(Filament::getTenant()), [...$fields, ...$expenseFields, ...$mappingFields, 'due_days', 'api_key'])
                        + ['due_days' => 30];
                })
                ->action(function (array $data, Action $action) {
                    try {
                        app(ErpNextConfiguration::class)->save(Filament::auth()->user(), Filament::getTenant(), $data);
                    } catch (HttpExceptionInterface $e) {
                        abort_if($e->getStatusCode() === 403, 403);
                        Notification::make()->title($e->getMessage())->danger()->send();
                        $action->halt();
                    }
                    Notification::make()->title($this->text('saved'))->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return [
            'description' => $this->text('description'),
            'origin' => config('clubunio-erpnext.origin'),
        ];
    }

    private function text(string $key): string
    {
        return trans('erpnext.'.$key);
    }
}
