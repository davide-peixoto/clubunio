<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Resources\FormMutation;
use App\ClubUnio\Services\ActiveTenant;
use App\ClubUnio\Services\ClubhouseAccess;
use App\ClubUnio\Services\ClubhouseHours;
use App\ClubUnio\Services\ClubhouseMenus;
use App\ClubUnio\Services\ClubhouseService;
use App\ClubUnio\Services\TenantDomainService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TagsInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class ClubhouseWorkspace extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public int $tenantId;

    #[Locked]
    public int $actorId;

    #[Locked]
    public string $guard;

    #[Locked]
    public string $host;

    #[Locked]
    public array $snapshot = [];

    public string $tab = 'overview';

    #[Locked]
    public bool $embedded = false;

    public string $menuStatus = 'all';

    public string $menuSearch = '';

    public int $menuPage = 1;

    public string $previewChannel = 'web';

    #[Locked]
    public ?string $imagePreviewId = null;

    public function generateMenuImageAction(): Action
    {
        return Action::make('generateMenuImage')->label(trans('clubhouse_images.generate'))->icon('heroicon-o-sparkles')
            ->visible(fn ()=>$this->imagePreviewId===null && $this->can('menus.write')
                && app(\App\ClubUnio\Services\TenantAiPolicy::class)->allows(...[...$this->context(),'clubhouse_menu_image']))
            ->schema(fn(array $arguments)=>[Hidden::make('revision'),Hidden::make('request_id'),
                Select::make('item')->label(trans('clubhouse_images.dish'))->required()->options(fn()=>app(\App\ClubUnio\Services\ClubhouseMenuImages::class)->choices(...[...$this->context(),(int)$arguments['id']])),
                Textarea::make('details')->label(trans('clubhouse_images.details'))->maxLength(500),
                Toggle::make('cost_consent')->label(trans('clubhouse_images.consent'))->helperText(trans('clubhouse_images.cost_hint'))->accepted()->required(),
            ])->fillForm(function(array $arguments){
                $row=app(ClubhouseMenus::class)->get(...[...$this->context(),(int)$arguments['id']]);
                return ['revision'=>$row['revision'],'request_id'=>(string)\Illuminate\Support\Str::uuid()];
            })->action(fn(array $arguments,array $data)=>FormMutation::run($this,function()use($arguments,$data){
                try {
                    $this->imagePreviewId=app(\App\ClubUnio\Services\ClubhouseMenuImages::class)->generate(...[...$this->context(),(int)$arguments['id'],$data]);
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                    if(!in_array($error->getStatusCode(),[409,429,503],true))throw $error;
                    throw \Illuminate\Validation\ValidationException::withMessages(['item'=>$error->getStatusCode()===503 ? trans('clubhouse_images.configuration_required') : ($error->getMessage() ?: trans('clubhouse.conflict'))]);
                }
                $this->tab='menus';
            }));
    }

    public function acceptMenuImageAction(): Action
    {
        return Action::make('acceptMenuImage')->label(trans('clubhouse_images.accept'))->icon('heroicon-o-check')
            ->visible(fn ()=>$this->imagePreviewId!==null && $this->can('menus.write'))
            ->action(fn()=>FormMutation::run($this,function(){
                app(\App\ClubUnio\Services\ClubhouseMenuImages::class)->accept(...[...$this->context(),$this->imagePreviewId]);$this->imagePreviewId=null;$this->saved();
            }));
    }

    public function discardMenuImageAction(): Action
    {
        return Action::make('discardMenuImage')->label(trans('clubhouse_images.discard'))->color('gray')
            ->visible(fn ()=>$this->imagePreviewId!==null && $this->can('menus.write'))
            ->action(fn()=>FormMutation::run($this,function(){
                app(\App\ClubUnio\Services\ClubhouseMenuImages::class)->discard(...[...$this->context(),$this->imagePreviewId]);$this->imagePreviewId=null;
            }));
    }

    private ?array $renderCapabilities = null;

    public function mount(int $tenantId, string $guard = 'clubunio', string $initialTab = 'overview', bool $embedded = false): void
    {
        abort_unless(in_array($guard, ['clubunio', 'portal'], true), 403);
        $this->tenantId = $tenantId;
        $this->guard = $guard;
        $this->actorId = (int) auth($guard)->id();
        $this->host = request()->getHost();
        if ($guard === 'clubunio') {
            $this->snapshot = request()->session()->get(app(ActiveTenant::class)->key(request()), []);
        }
        $this->context();
        $this->embedded = $embedded;
        $this->selectTab($initialTab);
    }

    private function context(): array
    {
        $actor = auth($this->guard)->user()?->fresh();
        abort_unless($actor && (int) $actor->id === $this->actorId && $this->host === request()->getHost(), 403);
        $tenant = Tenant::findOrFail($this->tenantId);
        $bound = app(TenantDomainService::class)->resolve(request());
        abort_if($bound && ! $bound->is($tenant), 404);
        if ($this->guard === 'clubunio') {
            app(ActiveTenant::class)->assertSnapshot(request(), $this->snapshot);
        }
        app(ClubhouseAccess::class)->authorize($actor, $tenant, 'view');

        return [$actor, $tenant];
    }

    public function can(string $ability): bool
    {
        if ($this->renderCapabilities !== null) {
            $key = match ($ability) {
                'hours.write' => 'hours_write', 'menus.write' => 'menus_write',
                'menus.publish' => 'menus_publish', 'view' => 'manage', default => null,
            };

            return $key !== null && $this->renderCapabilities[$key] === true;
        }
        return app(ClubhouseAccess::class)->allows(...[...$this->context(), $ability]);
    }

    public function selectTab(string $tab): void
    {
        [$actor, $tenant] = $this->context();
        abort_unless(in_array($tab, ['overview', 'hours', 'menus', 'access'], true), 422);
        abort_if($tab === 'access' && ! app(ClubhouseAccess::class)->administrator($actor, $tenant), 403);
        $this->tab = $tab;
    }

    public function updatedMenuStatus(): void
    {
        $this->menuPage = 1;
    }

    public function updatedMenuSearch(): void
    {
        $this->menuPage = 1;
    }

    private function saved(): void
    {
        Notification::make()->title(trans('clubhouse.saved'))->success()->send();
    }

    private function slotSchema(): array
    {
        return [Repeater::make('intervals')->label(trans('clubhouse.time_windows'))->addActionLabel(trans('clubhouse.add_time_window'))->minItems(1)->maxItems(8)->defaultItems(1)->columns(3)
            ->schema([TextInput::make('start')->label(trans('clubhouse.from_time'))->type('time')->required(),
                TextInput::make('end')->label(trans('clubhouse.to_time'))->type('time')->required(),
                Toggle::make('overnight')->label(trans('clubhouse.next_day'))->default(false)->required()])];
    }

    private function openingSchema(bool $edit): array
    {
        return [Hidden::make('revision')->dehydrated($edit),
            TextInput::make('title')->label(trans('clubhouse.label'))->required()->maxLength(160),
            DatePicker::make('starts_on')->label(trans('clubhouse.valid_from'))->required(),
            DatePicker::make('ends_on')->label(trans('clubhouse.valid_until')),
            CheckboxList::make('weekdays')->label(trans('clubhouse.repeat_days'))->columns(4)
                ->options(collect(range(1, 7))->mapWithKeys(fn ($day) => [$day => trans('clubhouse.weekday_'.$day)])->all())->default([]),
            ...$this->slotSchema(), Toggle::make('active')->label(trans('clubhouse.active'))->default(true)->required(),
            Select::make('scope')->label(trans('clubhouse.change_scope'))->default('all')->required()->live()->visible($edit)->dehydrated($edit)
                ->options(collect(['all', 'this', 'future'])->mapWithKeys(fn ($value) => [$value => trans('clubhouse.scope_'.$value)])->all()),
            DatePicker::make('on')->label(trans('clubhouse.occurrence'))->visible(fn (Get $get) => $edit && $get('scope') !== 'all')
                ->required(fn (Get $get) => $edit && $get('scope') !== 'all')->dehydrated(fn (Get $get) => $edit && $get('scope') !== 'all')];
    }

    public function newOpeningAction(): Action
    {
        return Action::make('newOpening')->label(trans('clubhouse.add_opening'))->icon('heroicon-o-plus')->schema($this->openingSchema(false))
            ->visible(fn () => $this->can('hours.write'))
            ->fillForm(fn () => ['starts_on' => now()->toDateString(), 'active' => true, 'weekdays' => [],
                'intervals' => [['start' => '18:00', 'end' => '22:00', 'overnight' => false]]])
            ->action(fn (array $data) => FormMutation::run($this, function () use ($data) {
                app(ClubhouseHours::class)->save(...[...$this->context(), null, $data]);
                $this->saved();
            }));
    }

    public function editOpeningAction(): Action
    {
        return Action::make('editOpening')->label(trans('clubhouse.edit'))->iconButton()->tooltip(trans('clubhouse.edit'))->icon('heroicon-o-pencil-square')->schema($this->openingSchema(true))
            ->visible(fn () => $this->can('hours.write'))->fillForm(function (array $arguments) {
                [, $tenant] = $this->context();
                $service = app(ClubhouseHours::class);
                $row = $service->rules($tenant)->where('id', (int) $arguments['id'])->firstOrFail();

                $data = (array) $row + ['scope' => 'all'];
                $data['weekdays'] = $service->decode($row->weekdays);
                $data['intervals'] = $service->decode($row->intervals);

                return $data;
            })
            ->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data) {
                app(ClubhouseHours::class)->save(...[...$this->context(), (int) $arguments['id'], $data]);
                $this->saved();
            }));
    }

    public function exceptionAction(): Action
    {
        return Action::make('exception')->label(trans('clubhouse.add_exception'))->icon('heroicon-o-calendar-days')
            ->visible(fn () => $this->can('hours.write'))->schema([DatePicker::make('date')->label(trans('clubhouse.date'))->required(),
                Toggle::make('closed')->label(trans('clubhouse.closed_day'))->default(true)->live()->required(),
                Repeater::make('intervals')->label(trans('clubhouse.time_windows'))->addActionLabel(trans('clubhouse.add_time_window'))->maxItems(8)->default([])
                    ->visible(fn (Get $get) => ! $get('closed'))->dehydrated()->schema([
                        TextInput::make('start')->label(trans('clubhouse.from_time'))->type('time')->required(),
                        TextInput::make('end')->label(trans('clubhouse.to_time'))->type('time')->required(),
                        Toggle::make('overnight')->label(trans('clubhouse.next_day'))->default(false)]),
                Textarea::make('note')->label(trans('clubhouse.internal_note'))->maxLength(500), Hidden::make('revision')->default(0)])
            ->fillForm(function (array $arguments) {
                [, $tenant] = $this->context();
                $service = app(ClubhouseHours::class);
                if (! ($arguments['id'] ?? null)) {
                    return ['date' => now()->toDateString(), 'closed' => true, 'intervals' => [], 'revision' => 0];
                }
                $row = $service->exceptions($tenant)->whereNull('rule_id')->where('id', (int) $arguments['id'])->firstOrFail();
                $data = (array) $row;
                $data['intervals'] = $service->decode($row->intervals);

                return $data;
            })->action(fn (array $data) => FormMutation::run($this, function () use ($data) {
                $data['intervals'] ??= [];
                app(ClubhouseHours::class)->saveException(...[...$this->context(), $data]);
                $this->saved();
            }));
    }

    public function removeExceptionAction(): Action
    {
        return Action::make('removeException')->label(trans('clubhouse.revert_exception'))->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()
            ->visible(fn () => $this->can('hours.write'))->schema([Hidden::make('revision')])
            ->fillForm(function (array $arguments) {
                [, $tenant] = $this->context();

                return ['revision' => app(ClubhouseHours::class)->exceptions($tenant)->where('id', (int) $arguments['id'])->firstOrFail()->revision];
            })->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data) {
                app(ClubhouseHours::class)->removeException(...[...$this->context(), (int) $arguments['id'], (int) $data['revision']]);
                $this->saved();
            }));
    }

    private function menuSchema(bool $edit): array
    {
        return [Hidden::make('revision')->dehydrated($edit),
            TextInput::make('title_de')->label(trans('clubhouse.title_de'))->required()->maxLength(160),
            TextInput::make('title_en')->label(trans('clubhouse.title_en'))->maxLength(160),
            Textarea::make('body_de')->label(trans('clubhouse.body_de'))->rows(8)->maxLength(20000),
            Textarea::make('body_en')->label(trans('clubhouse.body_en'))->rows(8)->maxLength(20000),
            ...$this->structuredSchema(),
            DatePicker::make('valid_from')->label(trans('clubhouse.valid_from'))->required(),
            DatePicker::make('valid_until')->label(trans('clubhouse.valid_until'))->required(),
            CheckboxList::make('channels')->label(trans('clubhouse.channels'))->options(['web' => trans('clubhouse.website'), 'app' => trans('clubhouse.app'), 'signage' => trans('clubhouse_signage.channel')])->default(['web', 'app'])];
    }

    private function structuredSchema(string $prefix = 'structured_content'): array
    {
        return [Hidden::make($prefix.'.version')->default(1),
            Repeater::make($prefix.'.sections')->label(trans('clubhouse_import.structured'))->default([])->maxItems(30)
                ->addActionLabel(trans('clubhouse_import.add_section'))->schema([
                    TextInput::make('title')->label(trans('clubhouse_import.section'))->required()->maxLength(160),
                    TextInput::make('title_en')->label(trans('clubhouse_signage.section_en'))->maxLength(160)->helperText(trans('clubhouse_signage.language_fallback')),
                    Select::make('category')->label(trans('clubhouse_signage.category'))->default('food')
                        ->options(collect(['food','softdrinks','beer','other'])->mapWithKeys(fn ($key) => [$key => trans('clubhouse_signage.'.$key)])->all()),
                    Repeater::make('items')->label(trans('clubhouse_import.items'))->default([])->maxItems(100)
                        ->addActionLabel(trans('clubhouse_import.add_item'))->schema([
                            TextInput::make('name')->label(trans('clubhouse_import.name'))->required()->maxLength(200),
                            Hidden::make('image'),
                            TextInput::make('name_en')->label(trans('clubhouse_signage.name_en'))->maxLength(200),
                            Textarea::make('description')->label(trans('clubhouse_import.description'))->maxLength(2000),
                            Textarea::make('description_en')->label(trans('clubhouse_signage.description_en'))->maxLength(2000),
                            TextInput::make('price_chf')->label(trans('clubhouse_import.price'))->inputMode('decimal')
                                ->regex('/^(?:0|[1-9][0-9]{0,4})\.[0-9]{2}$/D'),
                            TagsInput::make('allergens')->label(trans('clubhouse_import.allergens'))->default([]),
                            TagsInput::make('dietary')->label(trans('clubhouse_import.dietary'))->default([]),
                            TagsInput::make('allergens_en')->label(trans('clubhouse_signage.allergens_en'))->default([]),
                            TagsInput::make('dietary_en')->label(trans('clubhouse_signage.dietary_en'))->default([]),
                            Toggle::make('sold_out')->label(trans('clubhouse_signage.sold_out'))->default(false),
                        ]),
                ])];
    }

    public function importMenuAction(): Action
    {
        return Action::make('importMenu')->label(trans('clubhouse_import.import'))->icon('heroicon-o-document-arrow-up')
            ->visible(fn () => $this->can('menus.write')
                && app(\App\ClubUnio\Services\ClubhouseMenuImports::class)->supportsQueuedStart(...$this->context()))
            ->schema([Hidden::make('revision'), FileUpload::make('file')->label(trans('clubhouse_import.file'))->disk('local')
                ->acceptedFileTypes(['application/pdf','application/vnd.openxmlformats-officedocument.wordprocessingml.document','image/jpeg','image/png'])
                ->maxSize(10240)->storeFiles(false)->required(),
                Toggle::make('cost_consent')->label(trans('clubhouse_import.cost_consent'))->accepted()->required()])
            ->fillForm(fn (array $arguments) => ['revision'=>app(ClubhouseMenus::class)->get(...[...$this->context(),(int)$arguments['id']])['revision']])
            ->action(fn (array $arguments,array $data) => FormMutation::run($this,function () use ($arguments,$data) {
                $result = app(ClubhouseMenus::class)->startImport(...[...$this->context(),(int)$arguments['id'],(int)$data['revision'],$data['file']]);
                Notification::make()->title(trans('clubhouse_import.queued'))->body(trans('clubhouse_import.import_id').': '.$result['id'])->success()->send();
            }));
    }

    public function reviewImportAction(): Action
    {
        return Action::make('reviewImport')->label(trans('clubhouse_import.review'))->icon('heroicon-o-clipboard-document-check')
            ->visible(fn () => $this->can('menus.write')
                && app(\App\ClubUnio\Services\TenantAiPolicy::class)->allows(...[...$this->context(),'clubhouse_menu_import']))->schema([
                TextInput::make('import_id')->label(trans('clubhouse_import.import_id'))->integer()->required()->live()
                    ->afterStateUpdated(function ($state,Set $set) {
                        if (! $state) return;
                        $status = app(ClubhouseMenus::class)->importStatus(...[...$this->context(),(int)$state]);
                        $set('state',trans('clubhouse_import.'.$status['state']));
                        $set('source_name',$status['original_name']);
                        $set('warnings',implode("\n",array_map(fn ($code)=>trans('clubhouse_import.'.$code),array_merge($status['metadata']['warnings'] ?? [],$status['error_code'] ? [$status['error_code']] : []))));
                        $set('content',$status['content'] ?? ['version'=>1,'sections'=>[]]); $set('revision',$status['revision']);
                        $set('source_menu_id',$status['menu_id']);
                    }),
                TextInput::make('state')->label(trans('clubhouse.state'))->disabled()->dehydrated(false),
                TextInput::make('source_name')->label(trans('clubhouse_import.original'))->disabled()->dehydrated(false),
                Textarea::make('warnings')->label(trans('clubhouse_import.review'))->disabled()->dehydrated(false),
                Hidden::make('revision'), Hidden::make('source_menu_id'), ...$this->structuredSchema('content'),
                Toggle::make('reviewed')->label(trans('clubhouse_import.reviewed'))->accepted()->required(),
            ])->fillForm(function (array $arguments) {
                if (! ($arguments['import'] ?? null)) return [];
                $status = app(ClubhouseMenus::class)->importStatus(...[...$this->context(),(int)$arguments['import']]);
                return ['import_id'=>$status['id'],'revision'=>$status['revision'],'source_menu_id'=>$status['menu_id'],
                    'state'=>trans('clubhouse_import.'.$status['state']),'source_name'=>$status['original_name'],
                    'warnings'=>implode("\n",array_map(fn ($code)=>trans('clubhouse_import.'.$code),array_merge($status['metadata']['warnings'] ?? [],$status['error_code'] ? [$status['error_code']] : []))),
                    'content'=>$status['content'] ?? ['version'=>1,'sections'=>[]]];
            })->action(fn (array $arguments,array $data) => FormMutation::run($this,function () use ($arguments,$data) {
                abort_unless((int)$data['source_menu_id'] === (int)$arguments['id'],422);
                $data['content']['version'] = 1;
                app(ClubhouseMenus::class)->applyImport(...[...$this->context(),(int)$arguments['id'],(int)$data['revision'],(int)$data['import_id'],$data['content']]);
                $this->saved();
            }));
    }

    public function originalImportAction(): Action
    {
        return Action::make('originalImport')->label(trans('clubhouse_import.original'))->icon('heroicon-o-document-arrow-down')
            ->visible(fn () => $this->can('menus.write')
                && app(\App\ClubUnio\Services\TenantAiPolicy::class)->allows(...[...$this->context(),'clubhouse_menu_import']))
            ->action(function (array $arguments) {
                return app(\App\ClubUnio\Services\ClubhouseMenuImports::class)->original(...[...$this->context(),(int)$arguments['import']]);
            });
    }

    public function newMenuAction(): Action
    {
        return Action::make('newMenu')->label(trans('clubhouse.add_menu'))->icon('heroicon-o-plus')->schema($this->menuSchema(false))
            ->visible(fn () => $this->can('menus.write'))->fillForm(fn () => ['valid_from' => now()->toDateString(),
                'valid_until' => now()->addWeek()->toDateString(), 'channels' => ['web', 'app']])
            ->action(fn (array $data) => FormMutation::run($this, function () use ($data) {
                if (empty($data['structured_content']['sections'])) unset($data['structured_content']);
                else $data['structured_content']['version'] = 1;
                app(ClubhouseMenus::class)->save(...[...$this->context(), null, $data]);
                $this->saved();
            }));
    }

    public function editMenuAction(): Action
    {
        return Action::make('editMenu')->label(trans('clubhouse.edit'))->iconButton()->tooltip(trans('clubhouse.edit'))->icon('heroicon-o-pencil-square')->schema($this->menuSchema(true))
            ->visible(fn () => $this->can('menus.write'))
            ->fillForm(fn (array $arguments) => app(ClubhouseMenus::class)->get(...[...$this->context(), (int) $arguments['id']]))
            ->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data) {
                $old = app(ClubhouseMenus::class)->get(...[...$this->context(), (int)$arguments['id']]);
                if (empty($data['structured_content']['sections']) && $old['structured_content'] === null) unset($data['structured_content']);
                else $data['structured_content'] = ['version'=>1,'sections'=>$data['structured_content']['sections'] ?? []];
                app(ClubhouseMenus::class)->save(...[...$this->context(), (int) $arguments['id'], $data]);
                $this->saved();
            }));
    }

    public function uploadMenuAction(): Action
    {
        return Action::make('uploadMenu')->label(trans('clubhouse.upload_pdf'))->iconButton()->tooltip(trans('clubhouse.upload_pdf'))->icon('heroicon-o-arrow-up-tray')
            ->visible(fn () => $this->can('menus.write'))
            ->schema([Hidden::make('revision'), FileUpload::make('file')->label(trans('clubhouse.pdf'))->disk('local')
                ->acceptedFileTypes(['application/pdf'])->maxSize(10240)->storeFiles(false)->required()])
            ->fillForm(fn (array $arguments) => ['revision' => app(ClubhouseMenus::class)->get(...[...$this->context(), (int) $arguments['id']])['revision']])
            ->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data) {
                app(ClubhouseMenus::class)->upload(...[...$this->context(), (int) $arguments['id'], (int) $data['revision'], $data['file']]);
                $this->saved();
            }));
    }

    public function removePdfAction(): Action
    {
        return Action::make('removePdf')->label(trans('clubhouse.remove_pdf'))->iconButton()->tooltip(trans('clubhouse.remove_pdf'))->icon('heroicon-o-trash')->requiresConfirmation()
            ->visible(fn () => $this->can('menus.write'))->schema([Hidden::make('revision')])
            ->fillForm(fn (array $arguments) => ['revision' => app(ClubhouseMenus::class)->get(...[...$this->context(), (int) $arguments['id']])['revision']])
            ->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data) {
                app(ClubhouseMenus::class)->removeDocument(...[...$this->context(), (int) $arguments['id'], (int) $data['revision']]);
                $this->saved();
            }));
    }

    public function publishAction(): Action
    {
        return $this->menuTransition('publish');
    }

    public function withdrawAction(): Action
    {
        return $this->menuTransition('withdraw');
    }

    public function archiveAction(): Action
    {
        return $this->menuTransition('archive');
    }

    public function restoreAction(): Action
    {
        return $this->menuTransition('restore');
    }

    private function menuTransition(string $operation): Action
    {
        $ability = in_array($operation, ['publish', 'withdraw'], true) ? 'menus.publish' : 'menus.write';

        return Action::make($operation)->label(trans('clubhouse.'.$operation))->requiresConfirmation()->schema([Hidden::make('revision')])
            ->visible(fn () => $this->can($ability))
            ->fillForm(fn (array $arguments) => ['revision' => app(ClubhouseMenus::class)->get(...[...$this->context(), (int) $arguments['id']])['revision']])
            ->action(fn (array $arguments, array $data) => FormMutation::run($this, function () use ($arguments, $data, $operation) {
                app(ClubhouseMenus::class)->transition(...[...$this->context(), (int) $arguments['id'], (int) $data['revision'], $operation]);
                $this->saved();
            }));
    }

    public function settingsAction(): Action
    {
        return Action::make('settings')->label(trans('clubhouse.settings'))->icon('heroicon-o-cog-6-tooth')
            ->visible(fn () => app(ClubhouseAccess::class)->administrator(...$this->context()))
            ->schema([Toggle::make('public_enabled')->label(trans('clubhouse.public_enabled'))->required(),
                Select::make('timezone')->label(trans('clubhouse.timezone'))->searchable()->required()
                    ->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list())), Hidden::make('revision')])
            ->fillForm(fn () => app(ClubhouseService::class)->management(...$this->context())['settings'])
            ->action(fn (array $data) => FormMutation::run($this, function () use ($data) {
                app(ClubhouseService::class)->settings(...[...$this->context(), $data]);
                $this->saved();
            }));
    }

    public function grantAction(): Action
    {
        return Action::make('grant')->label(trans('clubhouse.assign_role'))->icon('heroicon-o-user-plus')
            ->visible(fn () => app(ClubhouseAccess::class)->administrator(...$this->context()))
            ->schema([Select::make('account_id')->label(trans('clubhouse.user'))->required()->searchable()->live()
                ->options(function () {
                    [, $tenant] = $this->context();

                    return DB::connection('clubunio')->table('clubora.tenant_accounts as m')->join('clubora.accounts as a', 'a.id', '=', 'm.account_id')
                        ->where('m.tenant_id', $tenant->id)->where('a.active', true)->orderBy('a.display_name')->pluck('a.display_name', 'a.id')->all();
                })->afterStateUpdated(function ($state, Set $set) {
                    [, $tenant] = $this->context();
                    $grant = DB::connection('clubunio')->table('clubora.clubhouse_grants')->where('tenant_id', $tenant->id)->where('account_id', (int) $state)->first();
                    foreach (['hours_write', 'menus_write', 'menus_publish', 'requests_write', 'requests_approve', 'active'] as $key) {
                        $set($key, (bool) ($grant?->{$key} ?? ($key === 'active')));
                    }
                    $set('revision', (int) ($grant->revision ?? 0));
                }), Toggle::make('hours_write')->label(trans('clubhouse.right_hours'))->default(false)->required(),
                Toggle::make('menus_write')->label(trans('clubhouse.right_menus'))->default(false)->required(),
                Toggle::make('menus_publish')->label(trans('clubhouse.right_publish'))->default(false)->required(),
                Toggle::make('requests_write')->label(trans('clubhouse_import.right_requests'))->default(false)
                    ->visible(fn ()=>$this->requestGrantFieldsReady())->dehydrated(fn ()=>$this->requestGrantFieldsReady()),
                Toggle::make('requests_approve')->label(trans('clubhouse_import.right_requests_approve'))->default(false)
                    ->visible(fn ()=>$this->requestGrantFieldsReady())->dehydrated(fn ()=>$this->requestGrantFieldsReady()),
                Toggle::make('active')->label(trans('clubhouse.active'))->default(true)->required(), Hidden::make('revision')->default(0),
                Textarea::make('reason')->label(trans('clubhouse.reason'))->minLength(10)->maxLength(500)->required()])
            ->action(fn (array $data) => FormMutation::run($this, function () use ($data) {
                $id = (int) $data['account_id'];
                unset($data['account_id']);
                app(ClubhouseAccess::class)->grant(...[...$this->context(), $id, $data]);
                $this->saved();
            }));
    }

    private function requestGrantFieldsReady(): bool
    {
        $key = self::class.'.request-grant-schema';
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key,\Illuminate\Support\Facades\Schema::connection('clubunio')->hasColumn('clubora.clubhouse_grants','requests_write')
                && \Illuminate\Support\Facades\Schema::connection('clubunio')->hasColumn('clubora.clubhouse_grants','requests_approve'));
        }
        return request()->attributes->get($key) === true;
    }

    public function render()
    {
        [$actor, $tenant] = $this->context();
        $data = app(ClubhouseService::class)->management($actor, $tenant, ['status' => $this->menuStatus, 'search' => $this->menuSearch, 'page' => $this->menuPage]);
        $this->renderCapabilities = $data['capabilities'];
        abort_unless(in_array($this->tab, ['overview', 'hours', 'menus', 'access'], true), 422);
        abort_if($this->tab === 'access' && ! $data['capabilities']['admin'], 403);
        abort_unless(in_array($this->previewChannel, ['web', 'app'], true), 422);
        $overview = app(ClubhouseService::class)->overview($tenant, $this->previewChannel);
        $menus = collect($data['menus']);
        $canStartMenuImport = app(\App\ClubUnio\Services\ClubhouseMenuImports::class)->supportsQueuedStart($actor, $tenant);
        $screenUrl = $this->guard === 'clubunio' && app(\App\ClubUnio\Services\ModulePermissionService::class)->allows($actor,$tenant,'signage','view')
            ? \App\ClubUnio\Pages\SignagePreview::getUrl(['displayMode'=>'clubhouse'],panel:'clubunio',tenant:$tenant) : null;
        $grants = $data['capabilities']['admin'] ? DB::connection('clubunio')->table('clubora.clubhouse_grants as g')
            ->join('clubora.accounts as a', 'a.id', '=', 'g.account_id')->where('g.tenant_id', $tenant->id)
            ->orderBy('a.display_name')->get(['g.*', 'a.display_name']) : collect();

        return view('clubunio.clubhouse.workspace', compact('tenant', 'data', 'overview', 'menus', 'grants', 'canStartMenuImport', 'screenUrl'));
    }
}
