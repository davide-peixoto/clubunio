<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Resources\FormMutation;
use App\ClubUnio\Services\{ActiveTenant, MaterialInventoryReconciliationService, MaterialInventoryService, TenantDomainService};
use Filament\Actions\{Action, ActionGroup};
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\{Checkbox, Hidden, Repeater, Select, Textarea, TextInput, Toggle};
use Filament\Notifications\Notification;
use Filament\Schemas\Components\{Section, Utilities\Get, Utilities\Set};
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\ArrayRecord;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Livewire\Attributes\{Locked, Url};
use Livewire\Component;

final class MaterialInventoryWorkspace extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    #[Locked]
    public int $tenantId;

    #[Locked]
    public int $actorId;

    #[Locked]
    public string $host;

    #[Locked]
    public array $snapshot = [];

    #[Url(except: 'stock')]
    public string $tab = 'stock';

    #[Locked]
    public array $balanceRevisions = [];

    #[Locked]
    public int $historyPage = 1;

    #[Locked]
    public ?array $selectedReceipt = null;

    private ?array $workspaceData = null;

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
        $this->actorId = (int) auth('clubunio')->id();
        $this->host = request()->getHost();
        $this->snapshot = request()->session()->get(app(ActiveTenant::class)->key(request()), []);
        $this->data();
        foreach (['team_season_id', 'member_id'] as $filter) {
            if (request()->filled($filter)) {
                $this->tableFilters[$filter] = ['value' => (string) request()->integer($filter)];
            }
        }
    }

    private function context(): array
    {
        $actor = auth('clubunio')->user()?->fresh();
        abort_unless($actor?->active && ! $actor->api_only && (int) $actor->id === $this->actorId, 403);
        abort_unless(request()->getHost() === $this->host, 419);
        $active = app(ActiveTenant::class);
        $active->assertSnapshot(request(), $this->snapshot);
        $tenant = $active->resolve(request());
        abort_unless($tenant instanceof Tenant && (int) $tenant->id === $this->tenantId && $actor->canAccessTenant($tenant), 403);
        $bound = app(TenantDomainService::class)->resolve(request());
        abort_if($bound && ! $bound->is($tenant), 403);

        return [$actor, $tenant];
    }

    private function data(): array
    {
        if ($this->workspaceData !== null) {
            return $this->workspaceData;
        }
        [$actor, $tenant] = $this->context();
        return $this->workspaceData = app(MaterialInventoryService::class)->workspace($actor, $tenant, ['page' => $this->historyPage]);
    }

    public function tabs(): array
    {
        $data = $this->data();
        $tabs = ['stock' => 'heroicon-o-archive-box', 'custody' => 'heroicon-o-users',
            'dress_sets' => 'heroicon-o-squares-2x2', 'movements' => 'heroicon-o-arrows-right-left'];
        if (array_key_exists('historical_receipts', $data)) {
            $tabs['historical_receipts'] = 'heroicon-o-document-text';
        }
        if ($data['capabilities']['manage']) {
            $tabs += ['articles' => 'heroicon-o-tag', 'locations' => 'heroicon-o-map-pin'];
            if (method_exists(app(MaterialInventoryService::class), 'saveLookup')) {
                $tabs['lookups'] = 'heroicon-o-adjustments-horizontal';
            }
        }
        if ($data['capabilities']['inventory'] || $data['capabilities']['season_close']) {
            $tabs['closing'] = 'heroicon-o-clipboard-document-check';
        }
        if ($data['capabilities']['chief']) {
            $tabs['legacy_review'] = 'heroicon-o-document-magnifying-glass';
        }
        return $tabs;
    }

    public function selectTab(string $tab): void
    {
        abort_unless(isset($this->tabs()[$tab]), 403);
        $this->tab = $tab;
        $this->resetTable();
    }

    public function historyPage(int $direction): void
    {
        $data = $this->data();
        abort_unless(in_array($direction, [-1, 1], true), 422);
        if ($direction === -1 || $data['pagination']['has_more']) {
            $this->historyPage = max(1, $this->historyPage + $direction);
            $this->workspaceData = null;
            $this->resetTable();
        }
    }

    public function historyHasMore(): bool
    {
        return (bool) $this->data()['pagination']['has_more'];
    }

    private function ui(string $key): string
    {
        return trans('material_inventory_ui.'.$key);
    }

    private function options(string $collection, string $key = 'id'): array
    {
        $data = $this->data();
        $rows = $data[$collection] ?? $data['lookups'][$collection] ?? [];
        return collect($rows)->pluck('name', $key)->all();
    }

    private function lookupLabel(string $kind, ?string $code): string
    {
        return (string) ($this->options($kind, 'code')[$code] ?? $code ?? '');
    }

    private function historyUrl(string $source, int $receipt, bool $original = false): string
    {
        $this->data();
        return route('clubunio.material-inventory.history', ['source' => $source, 'receipt' => $receipt] + ($original ? ['original' => 1] : []));
    }

    private function reviewHasPdf(array $record): bool
    {
        $source = match ($record['source_type']) { 'receipt' => 'receipt', 'legacy_receipt' => 'legacy', default => null };
        return $source && collect($this->data()['historical_receipts'] ?? [])->contains(fn ($receipt) => $receipt['source'] === $source
            && (int) $receipt['id'] === (int) $record['source_id'] && $receipt['pdf_available']);
    }

    private function pick(string $key, string $collection, bool $required = true, string $value = 'id'): Select
    {
        return Select::make($key)->label($this->ui($key))->options(fn () => $this->options($collection, $value))
            ->searchable()->required($required);
    }

    private function prints(string $path): array
    {
        return array_map(function (string $position) use ($path) {
            return Section::make($this->ui($position))->compact()->collapsible()->columns(2)->schema(array_map(
                fn (string $field) => TextInput::make($path.'.'.$position.'.'.$field)
                    ->label($this->ui($field === 'color' ? 'print_colour' : $field))->maxLength(200),
                ['sponsor', 'text', 'color', 'edition'],
            ));
        }, ['front', 'back', 'sleeve', 'shorts']);
    }

    private function catalogueSchema(string $kind): array
    {
        $fields = [TextInput::make('name')->label($this->ui('name'))->maxLength(200)->required()];
        if ($kind === 'articles') {
            $fields = [...$fields, $this->pick('kind_code', 'kinds', value: 'code'), $this->pick('group_code', 'groups', value: 'code'),
                Select::make('tracking')->label($this->ui('tracking'))->options([
                    'quantity' => $this->ui('quantity_tracking'), 'individual' => $this->ui('individual_tracking'),
                ])->required()->default('quantity'), $this->pick('dress_set_id', 'dress_sets', false),
                ...array_map(fn ($key) => TextInput::make($key)->label($this->ui($key))->maxLength(50), ['size', 'number', 'unit']),
                Section::make($this->ui('print_overrides'))->columnSpanFull()->schema($this->prints('print_overrides'))];
        } elseif ($kind === 'dress_sets') {
            $fields = [...$fields, $this->pick('team_season_id', 'teams', false), $this->pick('variant_code', 'dress_variants', value: 'code'),
                ...array_map(fn ($key) => TextInput::make($key)->label($this->ui($key))->maxLength(150), ['color', 'manufacturer', 'edition']),
                Section::make($this->ui('default_prints'))->columnSpanFull()->schema($this->prints('prints'))];
        } else {
            $fields = [...$fields, Select::make('kind')->label($this->ui('kind'))->required()->live()->options(collect(['warehouse', 'team', 'member', 'repair'])->mapWithKeys(fn ($key) => [$key => $this->ui($key)])),
                $this->pick('team_season_id', 'teams')->visible(fn (Get $get) => $get('kind') === 'team'),
                $this->pick('member_id', 'members')->visible(fn (Get $get) => $get('kind') === 'member'),
                $this->pick('accountable_member_id', 'members')->visible(fn (Get $get) => $get('kind') === 'team')];
        }
        return [...$fields, Toggle::make('active')->label($this->ui('active'))->default(true)];
    }

    private function normalizePrints(array $data): array
    {
        if (array_key_exists('unit', $data) && ! filled($data['unit'])) {
            unset($data['unit']);
        }
        // Blank optional controls inherit dress defaults instead of erasing them.
        foreach (['prints', 'print_overrides'] as $path) {
            if (isset($data[$path])) {
                $data[$path] = array_filter(array_map(fn ($fields) => array_filter($fields, fn ($value) => filled($value)), $data[$path]));
            }
        }
        return $data;
    }

    private function saved(): void
    {
        $this->workspaceData = null;
        $this->resetTable();
        Notification::make()->title($this->ui('saved'))->success()->send();
    }

    private function inventoryMutation(callable $operation, array $errorPrefixes = []): mixed
    {
        return FormMutation::run($this, function () use ($operation, $errorPrefixes) {
            try {
                return $operation();
            } catch (ValidationException $exception) {
                if (! $errorPrefixes) {
                    throw $exception;
                }
                $messages = [];
                foreach ($exception->errors() as $field => $errors) {
                    [$prefix] = explode('.', $field, 2);
                    $messages[isset($errorPrefixes[$prefix]) ? $errorPrefixes[$prefix].substr($field, strlen($prefix)) : $field] = $errors;
                }
                throw ValidationException::withMessages($messages);
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() !== 409) {
                    throw $exception;
                }
                Notification::make()->title($this->ui('conflict'))->body($exception->getMessage() ?: $this->ui('conflict_body'))->danger()->send();
                // Keep the mounted form and command UUID; a retry must not silently become a new booking.
                throw ValidationException::withMessages(['command_key' => $this->ui('conflict_body')]);
            }
        });
    }

    private function lookupAction(bool $edit = false): Action
    {
        $kinds = collect(['kinds', 'groups', 'conditions', 'dress_variants'])->mapWithKeys(fn ($kind) => [$kind => $this->ui($kind)])->all();
        return Action::make($edit ? 'editLookup' : 'createLookup')->label($this->ui($edit ? 'edit' : 'new_lookup'))
            ->icon($edit ? 'heroicon-o-pencil-square' : 'heroicon-o-plus')->slideOver()->modalWidth('2xl')
            ->visible(fn () => $this->data()['capabilities']['manage'] && method_exists(app(MaterialInventoryService::class), 'saveLookup'))
            ->schema([Select::make('kind')->label($this->ui('lookup_kind'))->options($kinds)->required()->disabled($edit)->dehydrated(),
                TextInput::make('code')->label($this->ui('code'))->maxLength(60)->regex('/^[a-z][a-z0-9_]*$/D')->required()->disabled($edit)->dehydrated(),
                TextInput::make('name_de')->label($this->ui('name_de'))->maxLength(150)->required(),
                TextInput::make('name_en')->label($this->ui('name_en'))->maxLength(150)->required(),
                Toggle::make('active')->label($this->ui('active'))->default(true), Hidden::make('revision')->default(0),
                Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
            ])->fillForm($edit ? fn (array $record) => $record + ['command_key' => (string) Str::uuid()] : null)
            ->modalSubmitActionLabel($this->ui('save'))
            ->action(function (array $data, ?array $record = null) use ($edit): void {
                [$actor, $tenant] = $this->context();
                $this->inventoryMutation(fn () => app(MaterialInventoryService::class)->saveLookup($actor, $tenant, $edit ? (int) $record['id'] : null, $data));
                $this->saved();
            });
    }

    private function dressLines(int $dress, int $location): array
    {
        $articles = collect($this->data()['articles'])->where('dress_set_id', $dress)->pluck('id')->all();
        return collect($this->data()['balances'])->filter(fn ($balance) => (int) $balance['location_id'] === $location
            && in_array($balance['article_id'], $articles, true) && $balance['quantity'] > 0)->map(fn ($balance) => [
                'article_id' => $balance['article_id'], 'quantity' => $balance['quantity'], 'condition_code' => $balance['condition_code'],
            ])->values()->all();
    }

    private function dressTransferAction(bool $recordAction = false): Action
    {
        $prefill = fn (Get $get, Set $set) => $set('lines', $this->dressLines((int) $get('dress_set_id'), (int) $get('from_location_id')));
        return Action::make('transferDressSet')->label($this->ui('transfer_dress_set'))->icon('heroicon-o-arrows-right-left')
            ->visible(fn () => $this->data()['capabilities']['transfer'] && method_exists(app(MaterialInventoryService::class), 'transferDressSet'))
            ->slideOver()->modalWidth('4xl')->modalDescription($this->ui('dress_transfer_confirmation'))
            ->schema([$this->pick('dress_set_id', 'dress_sets')->live()->disabled($recordAction)->dehydrated()->afterStateUpdated($prefill),
                $this->pick('from_location_id', 'locations')->live()->afterStateUpdated($prefill), $this->pick('to_location_id', 'locations'),
                Repeater::make('lines')->label($this->ui('items'))->minItems(1)->maxItems(100)->defaultItems(0)->columns(['default' => 1, 'md' => 2])
                    ->schema([$this->pick('article_id', 'articles')->options(fn (Get $get) => collect($this->data()['articles'])->where('dress_set_id', (int) $get('../../dress_set_id'))->pluck('name', 'id')->all()),
                        TextInput::make('quantity')->label($this->ui('quantity'))->integer()->minValue(1)->maxValue(10000)->required(),
                        $this->pick('condition_code', 'conditions', value: 'code'), $this->pick('to_condition_code', 'conditions', false, 'code'),
                    ])->addActionLabel($this->ui('add_item'))->columnSpanFull(),
                Textarea::make('note')->label($this->ui('note'))->maxLength(3000)->columnSpanFull(),
                Hidden::make('revision')->default(0), Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
            ])->fillForm(function (?array $record = null) use ($recordAction): array {
                $dress = $recordAction ? (int) $record['id'] : 0;
                $articleIds = collect($this->data()['articles'])->where('dress_set_id', $dress)->pluck('id')->all();
                $locations = collect($this->data()['balances'])->whereIn('article_id', $articleIds)->where('quantity', '>', 0)->pluck('location_id')->unique()->values();
                $location = $locations->count() === 1 ? (int) $locations->first() : null;
                return ['dress_set_id' => $dress ?: null, 'from_location_id' => $location, 'lines' => $location ? $this->dressLines($dress, $location) : [],
                    'revision' => 0, 'command_key' => (string) Str::uuid()];
            })->modalSubmitActionLabel($this->ui('book'))
            ->action(function (array $data): void {
                [$actor, $tenant] = $this->context();
                foreach ($data['lines'] as &$line) {
                    if (! filled($line['to_condition_code'] ?? null)) unset($line['to_condition_code']);
                }
                unset($line);
                $this->inventoryMutation(fn () => app(MaterialInventoryService::class)->transferDressSet($actor, $tenant, $data), ['items' => 'lines']);
                $this->saved();
            });
    }

    private function catalogueAction(string $kind, bool $edit = false): Action
    {
        $method = ['articles' => 'saveArticle', 'locations' => 'saveLocation', 'dress_sets' => 'saveDressSet'][$kind];
        $label = $edit ? 'edit' : ['articles' => 'new_article', 'locations' => 'new_location', 'dress_sets' => 'new_dress_set'][$kind];
        return Action::make($edit ? 'edit' : 'create')->label($this->ui($label))->icon($edit ? 'heroicon-o-pencil-square' : 'heroicon-o-plus')
            ->slideOver()->modalWidth('3xl')->schema([...$this->catalogueSchema($kind), Hidden::make('revision')->default(0), Hidden::make('command_key')->default(fn () => (string) Str::uuid())])
            ->fillForm($edit ? fn (array $record) => $record + ['command_key' => (string) Str::uuid()] : null)
            ->visible(fn () => $this->data()['capabilities']['manage'])
            ->modalSubmitActionLabel($this->ui('save'))
            ->action(function (array $data, ?array $record = null) use ($method, $edit): void {
                [$actor, $tenant] = $this->context();
                FormMutation::run($this, fn () => app(MaterialInventoryService::class)->{$method}($actor, $tenant, $edit ? (int) $record['id'] : null, $this->normalizePrints($data)));
                $this->saved();
            });
    }

    private function movementFields(string $operation): array
    {
        $fields = [$this->pick('article_id', 'articles')->live(),
            $this->pick('condition_code', 'conditions', value: 'code')->live(),
            TextInput::make($operation === 'stocktake' ? 'counted_quantity' : 'quantity')->label($this->ui($operation === 'stocktake' ? 'counted_quantity' : 'quantity'))
                ->integer()->minValue($operation === 'stocktake' ? 0 : 1)->maxValue(100000)->default(1)->required()];
        if ($operation === 'stocktake') {
            $fields[] = $this->pick('location_id', 'locations');
        } else {
            if ($operation !== 'receive') {
                $fields[] = $this->pick('from_location_id', 'locations')->live();
            }
            if ($operation !== 'dispose') {
                $target = $this->pick('to_location_id', 'locations');
                if (in_array($operation, ['return', 'receive'], true)) {
                    $target->options(fn () => collect($this->data()['locations'])->whereIn('kind', $operation === 'receive' ? ['warehouse'] : ['warehouse', 'repair', 'team'])->pluck('name', 'id')->all());
                }
                $fields[] = $target;
            }
        }
        if (in_array($operation, ['transfer', 'return'], true)) {
            $fields[] = $this->pick('to_condition_code', 'conditions', false, 'code');
        }
        if ($operation === 'dispose') {
            $fields[] = Select::make('disposition')->label($this->ui('disposition'))->required()->options([
                'write_off' => $this->ui('write_off'), 'destroy' => $this->ui('destruction'), 'lost' => $this->ui('loss')]);
        }
        $requiredReason = in_array($operation, ['dispose', 'stocktake'], true);
        $fields[] = Textarea::make($requiredReason ? 'reason' : 'note')->label($this->ui($requiredReason ? 'reason' : 'note'))
            ->maxLength(3000)->required($requiredReason)->columnSpanFull();
        return $fields;
    }

    public function openReceipt(int $receipt): void
    {
        [$actor, $tenant] = $this->context();
        $this->selectedReceipt = app(MaterialInventoryService::class)->receipt($actor, $tenant, $receipt);
        $this->dispatch('open-modal', id: 'material-receipt-'.$this->getId());
    }

    public function closeReceipt(): void
    {
        $this->selectedReceipt = null;
        $this->dispatch('close-modal', id: 'material-receipt-'.$this->getId());
    }

    public function confirmReceiptAction(): Action
    {
        return Action::make('confirmReceipt')->label($this->ui('confirm_receipt'))->icon('heroicon-o-check')
            ->visible(fn () => (bool) ($this->selectedReceipt['can_confirm'] ?? false))
            ->schema([Checkbox::make('accepted')->label(fn () => $this->selectedReceipt['snapshot']['confirmation'] ?? $this->ui('accept_receipt'))->required()->accepted(),
                Hidden::make('revision')->default(fn () => $this->selectedReceipt['revision']),
                Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
            ])->action(function (array $data): void {
                [$actor, $tenant] = $this->context();
                abort_unless($this->selectedReceipt, 404);
                $this->selectedReceipt = FormMutation::run($this, fn () => app(MaterialInventoryService::class)->confirmReceipt($actor, $tenant, $this->selectedReceipt['id'], $data));
                $this->saved();
            });
    }

    private function stageHistoryAction(): Action
    {
        return Action::make('stageHistory')->label($this->ui('stage_history'))->icon('heroicon-o-arrow-path')
            ->visible(fn () => $this->data()['capabilities']['chief'])->requiresConfirmation()->modalDescription($this->ui('historical_evidence'))
            ->action(function (): void {
                [$actor, $tenant] = $this->context();
                app(MaterialInventoryReconciliationService::class)->stage($actor, $tenant);
                $this->saved();
            });
    }

    private function reconcileAction(): Action
    {
        return Action::make('reconcile')->label($this->ui('reconcile'))->icon('heroicon-o-clipboard-document-check')
            ->visible(fn (array $record) => $this->data()['capabilities']['chief'] && $this->data()['capabilities']['inventory'] && $record['state'] === 'pending')
            ->slideOver()->modalWidth('2xl')->modalDescription($this->ui('historical_evidence'))
            ->schema([$this->pick('article_id', 'articles'), $this->pick('location_id', 'locations'),
                $this->pick('condition_code', 'conditions', value: 'code'),
                TextInput::make('counted_quantity')->label($this->ui('counted_quantity'))->integer()->minValue(0)->maxValue(1000000)->required(),
                Textarea::make('evidence')->label($this->ui('evidence'))->minLength(10)->maxLength(3000)->required(),
                Hidden::make('revision'), Hidden::make('command_key'),
            ])->fillForm(function (array $record): array {
                $this->captureBalances();
                return ['revision' => $record['revision'], 'command_key' => (string) Str::uuid()];
            })->action(function (array $record, array $data): void {
                [$actor, $tenant] = $this->context();
                $data['balance_revision'] = $this->balanceRevisions[$data['article_id'].':'.$data['location_id'].':'.$data['condition_code']] ?? 0;
                FormMutation::run($this, fn () => app(MaterialInventoryReconciliationService::class)->reconcile($actor, $tenant, (int) $record['id'], $data));
                $this->saved();
            });
    }

    private function captureBalances(): void
    {
        $this->balanceRevisions = collect($this->data()['balances'])->mapWithKeys(fn ($row) => [
            $row['article_id'].':'.$row['location_id'].':'.$row['condition_code'] => (int) $row['revision'],
        ])->all();
    }

    private function operationAction(string $operation, bool $recordAction = false): Action
    {
        $capability = ['receive' => 'manage', 'transfer' => 'transfer', 'return' => 'transfer', 'dispose' => 'dispose', 'stocktake' => 'inventory'][$operation];
        $icons = ['receive' => 'arrow-down-tray', 'transfer' => 'arrows-right-left', 'return' => 'arrow-uturn-left', 'dispose' => 'archive-box-x-mark', 'stocktake' => 'clipboard-document-check'];
        return Action::make($operation)->label($this->ui($operation))->icon('heroicon-o-'.$icons[$operation])
            ->visible(fn () => $this->data()['capabilities'][$capability])->slideOver()->modalWidth('2xl')
            ->color($operation === 'dispose' ? 'danger' : 'primary')->modalDescription($this->ui('movement_confirmation'))
            ->schema([...$this->movementFields($operation), Hidden::make('revision')->default(0), Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
                Hidden::make('balance_revision')->default(0)])
            ->fillForm(function (?array $record = null) use ($recordAction, $operation): array {
                if ($operation === 'stocktake') {
                    $this->captureBalances();
                }
                return ['revision' => 0, 'command_key' => (string) Str::uuid(), 'quantity' => 1] + ($recordAction && $record ? [
                    'article_id' => $record['article_id'], 'condition_code' => $record['condition_code'],
                    'location_id' => $record['location_id'], 'from_location_id' => $record['location_id'],
                    'counted_quantity' => $record['quantity'], 'balance_revision' => $record['revision'],
                ] : []);
            })
            ->modalSubmitActionLabel($this->ui('book'))
            ->action(function (array $data) use ($operation): void {
                [$actor, $tenant] = $this->context();
                if (! filled($data['to_condition_code'] ?? null)) {
                    unset($data['to_condition_code']);
                }
                if ($operation === 'stocktake') {
                    $key = $data['article_id'].':'.$data['location_id'].':'.$data['condition_code'];
                    $data['balance_revision'] = $this->balanceRevisions[$key] ?? 0;
                }
                $method = $operation === 'return' ? 'returnMaterial' : $operation;
                FormMutation::run($this, fn () => app(MaterialInventoryService::class)->{$method}($actor, $tenant, $data));
                $this->saved();
            });
    }

    private function personalLocationAction(): Action
    {
        return Action::make('personalLocation')->label($this->ui('personal_location'))->icon('heroicon-o-user-plus')->slideOver()
            ->visible(fn () => $this->data()['capabilities']['transfer'])
            ->schema([TextInput::make('name')->label($this->ui('name'))->required()->maxLength(200),
                $this->pick('team_season_id', 'teams'), $this->pick('member_id', 'members'),
                Hidden::make('kind')->default('member'), Hidden::make('revision')->default(0),
                Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
            ])->modalSubmitActionLabel($this->ui('save'))
            ->action(function (array $data): void {
                [$actor, $tenant] = $this->context();
                FormMutation::run($this, fn () => app(MaterialInventoryService::class)->saveLocation($actor, $tenant, null, $data));
                $this->saved();
            });
    }

    public function closeSeasonAction(): Action
    {
        $seasons = fn () => collect($this->data()['teams'])->groupBy('season_id')->map(fn ($teams, $id) => trans('material_inventory_ui.season_reference', ['id' => $id]).' · '.$teams->pluck('name')->take(2)->join(', '))->all();
        return Action::make('closeSeason')->label($this->ui('close_season'))->icon('heroicon-o-calendar-days')->slideOver()
            ->visible(fn () => $this->data()['capabilities']['season_close'])->modalDescription($this->ui('closing_confirmation'))
            ->schema([Select::make('season_id')->label($this->ui('season_id'))->options($seasons)->required()->live(),
                Select::make('target_season_id')->label($this->ui('target_season_id'))->options($seasons)->live(),
                Repeater::make('transfers')->label($this->ui('items'))->schema([
                    $this->pick('from_location_id', 'locations')->options(fn (Get $get) => $this->seasonLocations($get('../../season_id'), false)),
                    $this->pick('to_location_id', 'locations')->options(fn (Get $get) => $this->seasonLocations($get('../../target_season_id'), true)),
                ])->columns(2)->defaultItems(1)->addActionLabel($this->ui('add_item')),
                Textarea::make('reason')->label($this->ui('reason'))->required()->maxLength(3000),
                Hidden::make('revision')->default(0), Hidden::make('command_key')->default(fn () => (string) Str::uuid()),
            ])->modalSubmitActionLabel($this->ui('close_season'))
            ->action(function (array $data): void {
                [$actor, $tenant] = $this->context();
                FormMutation::run($this, fn () => app(MaterialInventoryService::class)->closeSeason($actor, $tenant, $data));
                $this->saved();
            });
    }

    private function seasonLocations($season, bool $includeWarehouse): array
    {
        $teamIds = collect($this->data()['teams'])->where('season_id', $season)->pluck('id')->all();
        return collect($this->data()['locations'])->filter(fn ($location) => $includeWarehouse && $location['kind'] === 'warehouse'
            || in_array($location['kind'], ['team', 'member'], true) && in_array($location['team_season_id'], $teamIds, true))->pluck('name', 'id')->all();
    }

    private function tableRows(?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator|Collection
    {
        $data = $this->data();
        abort_unless(isset($this->tabs()[$this->tab]), 403);
        $source = match ($this->tab) { 'stock', 'custody', 'closing' => 'balances', default => $this->tab };
        $articles = collect($data['articles'])->keyBy('id');
        $locations = collect($data['locations'])->keyBy('id');
        $sets = collect($data['dress_sets'])->keyBy('id');
        $records = $source === 'lookups'
            ? collect($data['lookups'])->flatMap(fn ($rows, $kind) => collect($rows)->map(fn ($row) => $row + ['kind' => $kind]))
            : collect($data[$source]);
        $rows = $records->map(function (array $row) use ($articles, $locations, $sets) {
            $article = $articles[$row['article_id'] ?? 0] ?? [];
            $location = $locations[$row['location_id'] ?? 0] ?? [];
            return $row + [ArrayRecord::getKeyName() => ($this->tab === 'historical_receipts' ? $row['source'].':' : '').$row['id'],
                'article_name' => $article['name'] ?? '', 'location_name' => $location['name'] ?? '',
                'location_kind' => $location['kind'] ?? '', 'team_season_id' => $location['team_season_id'] ?? null,
                'member_id' => $location['member_id'] ?? null,
                'from_name' => $locations[$row['from_location_id'] ?? 0]['name'] ?? '',
                'to_name' => $locations[$row['to_location_id'] ?? 0]['name'] ?? '',
                'can_read_receipt' => isset($locations[$row['to_location_id'] ?? 0]),
                'dress_name' => $sets[$row['dress_set_id'] ?? $article['dress_set_id'] ?? 0]['name'] ?? '',
                'size' => $article['size'] ?? '', 'number' => $article['number'] ?? '',
                'dress_set_id' => $article['dress_set_id'] ?? null,
            ];
        });
        if ($this->tab === 'custody') {
            $rows = $rows->whereIn('location_kind', ['member', 'team']);
        }
        foreach (['location_id', 'article_id', 'team_season_id', 'member_id', 'dress_set_id', 'condition_code', 'kind', 'active', 'source'] as $field) {
            if (filled($value = $filters[$field]['value'] ?? null)) {
                $rows = $rows->filter(fn ($row) => (string) (is_bool($row[$field] ?? null) ? (int) $row[$field] : ($row[$field] ?? '')) === (string) $value);
            }
        }
        if (filled($search)) {
            $needle = mb_strtolower(mb_substr($search, 0, 150));
            $rows = $rows->filter(fn ($row) => Str::contains(mb_strtolower(implode(' ', array_filter($row, 'is_scalar'))), $needle));
        }
        $allowedSort = ['id', 'name', 'article_name', 'location_name', 'quantity', 'size', 'number', 'created_at', 'kind', 'kind_code', 'variant_code', 'state',
            'dress_name', 'color', 'manufacturer', 'edition', 'team_season_id', 'member_id', 'condition_code', 'source_type', 'source_id', 'code', 'active', 'title', 'source'];
        $sort = in_array($sortColumn, $allowedSort, true) ? $sortColumn : 'id';
        $rows = $rows->sortBy($sort, SORT_NATURAL, $sortDirection === 'desc')->values();
        if ($this->tab === 'movements') {
            return $rows;
        }
        $size = in_array((int) $recordsPerPage, [10, 25, 50], true) ? (int) $recordsPerPage : 25;
        $page = max(1, (int) $page);
        return new LengthAwarePaginator($rows->forPage($page, $size)->values(), $rows->count(), $size, $page);
    }

    public function table(Table $table): Table
    {
        abort_unless(isset($this->tabs()[$this->tab]), 403);
        $col = fn ($key, $label = null) => TextColumn::make($key)->label($this->ui($label ?? $key))->wrap()->sortable();
        $columns = match ($this->tab) {
            'articles' => [$col('name')->searchable(), $col('kind_code', 'kind')->formatStateUsing(fn ($state) => $this->lookupLabel('kinds', $state)), $col('size'), $col('number'), $col('dress_name', 'dress_set_id')],
            'dress_sets' => [$col('name')->searchable(), $col('variant_code', 'kind')->formatStateUsing(fn ($state) => $this->lookupLabel('dress_variants', $state)), $col('color'), $col('manufacturer'), $col('edition')],
            'locations' => [$col('name')->searchable(), $col('kind')->formatStateUsing(fn ($state) => $this->ui($state)), $col('team_season_id')->formatStateUsing(fn ($state) => $this->options('teams')[$state] ?? $state), $col('member_id')->formatStateUsing(fn ($state) => $this->options('members')[$state] ?? $state)],
            'lookups' => [$col('name')->searchable(), $col('kind', 'lookup_kind')->formatStateUsing(fn ($state) => $this->ui($state)), $col('code'),
                $col('active', 'status')->badge()->formatStateUsing(fn ($state) => $this->ui($state ? 'active' : 'inactive'))->color(fn ($state) => $state ? 'success' : 'gray')],
            'historical_receipts' => [$col('title', 'name')->searchable(), $col('source')->formatStateUsing(fn ($state) => $this->ui($state === 'legacy' ? 'imported_receipt' : 'receipt')),
                $col('member_id')->formatStateUsing(fn ($state) => $this->options('members')[$state] ?? $state),
                $col('state', 'status')->badge()->formatStateUsing(fn ($state) => trans()->has('material_inventory_ui.'.$state) ? $this->ui($state) : $state)],
            'movements' => [$col('created_at', 'date')->dateTime('d.m.Y H:i'), $col('operation')->formatStateUsing(fn ($state) => $this->ui($state)), $col('article_name', 'article'), $col('quantity')->numeric(), $col('from_name', 'source_location_id'), $col('to_name', 'target_location_id'), $col('receipt_id')],
            'legacy_review' => [$col('source_type')->formatStateUsing(fn ($state) => $this->ui($state)), $col('source_id', 'reference'), $col('state', 'status')->badge()
                ->formatStateUsing(fn ($state) => $this->ui($state))->color(fn ($state) => $state === 'resolved' ? 'success' : 'warning')],
            default => [$col('article_name', 'article')->searchable(), $col('location_name', 'location'), $col('dress_name', 'dress_set_id'), $col('size'), $col('number'), $col('condition_code', 'condition')->formatStateUsing(fn ($state) => $this->lookupLabel('conditions', $state)), $col('quantity')->numeric()],
        };
        $recordActions = [Action::make('details')->label($this->ui('detail'))->icon('heroicon-o-eye')->iconButton()->tooltip($this->ui('detail'))
            ->slideOver()->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel($this->ui('close'))
            ->modalContent(fn (array $record) => view('clubunio.material-inventory.details', $this->details($record)))];
        $header = [];
        if (in_array($this->tab, ['articles', 'dress_sets', 'locations'], true)) {
            $header[] = $this->catalogueAction($this->tab);
            $recordActions[] = $this->catalogueAction($this->tab, true)->iconButton()->tooltip($this->ui('edit'));
            if ($this->tab === 'dress_sets') {
                $header[] = $this->dressTransferAction();
                $recordActions[] = $this->dressTransferAction(true)->iconButton()->tooltip($this->ui('transfer_dress_set'));
            }
        } elseif ($this->tab === 'lookups') {
            $header[] = $this->lookupAction();
            $recordActions[] = $this->lookupAction(true)->iconButton()->tooltip($this->ui('edit'));
        } elseif (in_array($this->tab, ['stock', 'custody', 'closing'], true)) {
            if ($this->tab !== 'closing') {
                $header = [$this->operationAction('receive'), $this->operationAction('transfer'), $this->operationAction('return')];
                if ($this->tab === 'custody') {
                    $header[] = $this->personalLocationAction();
                }
            }
            $recordActions[] = ActionGroup::make(array_map(fn ($op) => $this->operationAction($op, true), ['transfer', 'return', 'stocktake', 'dispose']))->icon('heroicon-o-ellipsis-vertical');
            $header[] = ActionGroup::make([$this->operationAction('stocktake'), $this->operationAction('dispose'), $this->closeSeasonAction()]);
        } elseif ($this->tab === 'movements') {
            $recordActions[] = Action::make('viewReceipt')->label($this->ui('receipt'))->icon('heroicon-o-clipboard-document-check')->iconButton()->tooltip($this->ui('receipt'))
                ->visible(fn (array $record) => filled($record['receipt_id']) && $record['can_read_receipt'])->action(fn (array $record) => $this->openReceipt((int) $record['receipt_id']));
            $recordActions[] = Action::make('receipt')->label($this->ui('receipt'))->icon('heroicon-o-document-text')->iconButton()->tooltip($this->ui('receipt'))
                ->visible(fn (array $record) => filled($record['receipt_id']) && $record['can_read_receipt'])->url(function (array $record) {
                    $this->data();
                    return route('clubunio.material-inventory.receipt.pdf', ['receipt' => (int) $record['receipt_id']]);
                })->openUrlInNewTab();
        } elseif ($this->tab === 'legacy_review') {
            $header[] = $this->stageHistoryAction();
            $recordActions[] = $this->reconcileAction();
            $recordActions[] = Action::make('historyPdf')->label($this->ui('receipt'))->icon('heroicon-o-document-text')->iconButton()->tooltip($this->ui('receipt'))
                ->visible(fn (array $record) => $this->reviewHasPdf($record))
                ->url(fn (array $record) => $this->historyUrl($record['source_type'] === 'receipt' ? 'receipt' : 'legacy', (int) $record['source_id']))->openUrlInNewTab();
        } elseif ($this->tab === 'historical_receipts') {
            $recordActions[] = Action::make('viewReceipt')->label($this->ui('receipt'))->icon('heroicon-o-clipboard-document-check')->iconButton()->tooltip($this->ui('receipt'))
                ->visible(fn (array $record) => $record['source'] === 'receipt')->action(fn (array $record) => $this->openReceipt((int) $record['id']));
            $recordActions[] = Action::make('historyPdf')->label($this->ui('receipt'))->icon('heroicon-o-document-text')->iconButton()->tooltip($this->ui('receipt'))
                ->visible(fn (array $record) => $record['pdf_available'])
                ->url(fn (array $record) => $this->historyUrl($record['source'], (int) $record['id']))->openUrlInNewTab();
            $recordActions[] = Action::make('historyOriginal')->label($this->ui('original'))->icon('heroicon-o-document-arrow-down')->iconButton()->tooltip($this->ui('original'))
                ->visible(fn (array $record) => $record['source'] === 'legacy' && $record['pdf_available'])
                ->url(fn (array $record) => $this->historyUrl('legacy', (int) $record['id'], true))->openUrlInNewTab();
        }
        if ($this->tab === 'movements') {
            foreach ($columns as $column) {
                $column->sortable(false);
            }
        }
        $filters = $this->tab === 'lookups' ? [
            SelectFilter::make('kind')->label($this->ui('lookup_kind'))->options(collect(['kinds', 'groups', 'conditions', 'dress_variants'])->mapWithKeys(fn ($kind) => [$kind => $this->ui($kind)])->all()),
            SelectFilter::make('active')->label($this->ui('status'))->options(['1' => $this->ui('active'), '0' => $this->ui('inactive')]),
        ] : ($this->tab === 'historical_receipts' ? [
            SelectFilter::make('source')->label($this->ui('source'))->options(['receipt' => $this->ui('receipt'), 'legacy' => $this->ui('imported_receipt')]),
            SelectFilter::make('member_id')->label($this->ui('member'))->options(fn () => $this->options('members'))->searchable(),
        ] : [
            SelectFilter::make('team_season_id')->label($this->ui('team'))->options(fn () => $this->options('teams'))->searchable(),
            SelectFilter::make('member_id')->label($this->ui('member'))->options(fn () => $this->options('members'))->searchable(),
            SelectFilter::make('location_id')->label($this->ui('location'))->options(fn () => $this->options('locations'))->searchable(),
            SelectFilter::make('article_id')->label($this->ui('article'))->options(fn () => $this->options('articles'))->searchable(),
        ]);
        return $table->records($this->tableRows(...))->columns($columns)->filters($filters)->deferFilters(false)->headerActions($header)->recordActions($recordActions)->paginated($this->tab !== 'movements')
            ->paginationPageOptions([10, 25, 50])->defaultPaginationPageOption(25)
            ->emptyStateHeading($this->ui('empty'))->emptyStateDescription(null);
    }

    private function details(array $record): array
    {
        $data = $this->data();
        $article = in_array($this->tab, ['articles'], true) ? $record : collect($data['articles'])->firstWhere('id', $record['article_id'] ?? null);
        $dress = $this->tab === 'dress_sets' ? $record : collect($data['dress_sets'])->firstWhere('id', $article['dress_set_id'] ?? null);
        $prints = $article ? array_replace_recursive($dress['prints'] ?? [], $article['print_overrides'] ?? []) : ($dress['prints'] ?? []);
        $items = $dress ? collect($data['articles'])->where('dress_set_id', $dress['id'])->values()->all() : [];
        $evidenceLinks = [];
        if ($this->tab === 'legacy_review') {
            $references = match ($record['source_type']) {
                'receipt' => ['receipt:'.$record['source_id']], 'legacy_receipt' => ['legacy:'.$record['source_id']],
                'team_material' => collect($record['details']['handovers'] ?? [])->pluck('receipt_id')->filter()->map(fn ($id) => 'receipt:'.$id)->all(),
                default => [],
            };
            foreach ($data['historical_receipts'] ?? [] as $receipt) {
                if ($receipt['pdf_available'] && in_array($receipt['source'].':'.$receipt['id'], $references, true)) {
                    $evidenceLinks[] = ['title' => $receipt['title'], 'url' => $this->historyUrl($receipt['source'], (int) $receipt['id'])];
                    if ($receipt['source'] === 'legacy') {
                        $evidenceLinks[] = ['title' => $receipt['title'].' · '.$this->ui('original'), 'url' => $this->historyUrl('legacy', (int) $receipt['id'], true)];
                    }
                }
            }
        }
        return compact('record', 'article', 'dress', 'prints', 'items', 'evidenceLinks');
    }

    public function render()
    {
        $data = $this->data();
        abort_unless($data['capabilities']['view'] && isset($this->tabs()[$this->tab]), 403);
        if ($this->selectedReceipt) {
            [$actor, $tenant] = $this->context();
            $this->selectedReceipt = app(MaterialInventoryService::class)->receipt($actor, $tenant, $this->selectedReceipt['id']);
        }
        return view('clubunio.material-inventory.workspace');
    }
}
