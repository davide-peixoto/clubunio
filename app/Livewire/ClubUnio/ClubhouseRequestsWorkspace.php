<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{ActiveTenant, ClubhouseRequestService, ClubhouseReservationAccess, ClubhouseReservationService, TenantDomainService};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\{Select, Textarea, TextInput, Toggle};
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;

final class ClubhouseRequestsWorkspace extends Component implements HasActions, HasSchemas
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

    #[Locked]
    public ?array $selected = null;

    #[Locked]
    public string $requestKey;

    public string $viewMode = 'list';

    public string $date = '';

    public array $filters = ['scope' => 'own', 'status' => '', 'kind' => '', 'resource_id' => '', 'assigned' => 'all', 'search' => '', 'page' => 1];

    public array $draft = ['kind' => 'reservation', 'resource_id' => '', 'starts_at' => '', 'ends_at' => '', 'people' => 1,
        'subject' => '', 'message' => '', 'contact_name' => '', 'contact_email' => '', 'contact_phone' => '', 'special_opening_requested' => false];

    public string $reply = '';

    public bool $approveSpecialOpening = false;

    public string $specialOpeningReason = '';

    public bool $creating = false;

    public string $adminPanel = '';

    public array $resourceForm = [];

    public array $settingsForm = [];

    public array $blockForm = [];

    private function reservationResources(): array
    {
        [$actor, $tenant] = $this->context();
        return app(ClubhouseReservationService::class)->resources($actor, $tenant);
    }

    public function draftSchema(Schema $schema): Schema
    {
        $resources = $this->reservationResources();
        return $schema->statePath('draft')->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('kind')->label(trans('clubhouse_requests.kind'))->options(collect(['inquiry', 'reservation'])->mapWithKeys(fn ($kind) => [$kind => trans('clubhouse_requests.'.$kind)]))->live()->required(),
            Select::make('resource_id')->label(trans('clubhouse_requests.resource'))->placeholder(trans('clubhouse_requests.general_inquiry'))
                ->options(collect($resources['resources'])->filter(fn ($r) => $r['active'] && $r['requestable'])->pluck('name', 'id'))->searchable()
                ->required(fn (Get $get) => $get('kind') === 'reservation'),
            ...array_map(fn ($key) => TextInput::make($key)->label(trans('clubhouse_requests.'.$key))->type('datetime-local')->suffix($resources['settings']['timezone'])
                ->required(fn (Get $get) => $get('kind') === 'reservation'), ['starts_at', 'ends_at']),
            TextInput::make('people')->label(trans('clubhouse_requests.people'))->integer()->minValue(1)->maxValue($resources['settings']['max_people'])->required(),
            TextInput::make('subject')->label(trans('clubhouse_requests.subject'))->maxLength(160)->required(),
            TextInput::make('contact_name')->label(trans('clubhouse_requests.contact_name'))->maxLength(160)->required(),
            TextInput::make('contact_email')->label(trans('clubhouse_requests.contact_email'))->email()->maxLength(254)->required(),
            TextInput::make('contact_phone')->label(trans('clubhouse_requests.contact_phone'))->tel()->maxLength(80),
            Textarea::make('message')->label(trans('clubhouse_requests.message'))->rows(4)->maxLength(10000)->required()->columnSpanFull(),
            Toggle::make('special_opening_requested')->label(trans('clubhouse_requests.special_opening_requested'))->visible($resources['settings']['allow_special_opening_requests'])->columnSpanFull(),
        ]);
    }

    public function configurationSchema(Schema $schema): Schema
    {
        $resources = $this->reservationResources();
        $components = match ($this->adminPanel) {
            'resources' => [
                TextInput::make('name_de')->label(trans('clubhouse_requests.name_de'))->maxLength(160)->required(),
                TextInput::make('name_en')->label(trans('clubhouse_requests.name_en'))->maxLength(160),
                TextInput::make('capacity')->label(trans('clubhouse_requests.capacity'))->integer()->minValue(1)->maxValue(10000)->required(),
                ...array_map(fn ($key) => Toggle::make($key)->label(trans('clubhouse_requests.'.$key)), ['exclusive', 'active', 'requestable']),
            ],
            'settings' => [
                ...array_map(fn ($key) => Toggle::make($key)->label(trans('clubhouse_requests.'.$key))->columnSpanFull(), ['requests_public_enabled', 'allow_special_opening_requests']),
                ...array_map(fn ($key, $max) => TextInput::make($key)->label(trans('clubhouse_requests.'.$key))->integer()->minValue(1)->maxValue($max)->required(), ['max_people', 'max_duration_hours', 'horizon_days'], [10000, 168, 730]),
            ],
            'blocks' => [
                Select::make('resource_id')->label(trans('clubhouse_requests.resource'))->options(collect($resources['resources'])->pluck('name', 'id'))->searchable()->required(),
                ...array_map(fn ($key) => TextInput::make($key)->label(trans('clubhouse_requests.'.$key))->type('datetime-local')->suffix($resources['settings']['timezone'])->required(), ['starts_at', 'ends_at']),
                TextInput::make('reason')->label(trans('clubhouse_requests.reason'))->maxLength(500)->required(),
                Toggle::make('active')->label(trans('clubhouse_requests.active')),
            ],
            default => [],
        };
        $path = match ($this->adminPanel) { 'resources' => 'resourceForm', 'blocks' => 'blockForm', default => 'settingsForm' };
        return $schema->statePath($path)->columns(['default' => 1, 'sm' => 2])->components($components);
    }

    public function transitionAction(): Action
    {
        return Action::make('transition')->label(fn (array $arguments) => trans('clubhouse_requests.op_'.($arguments['operation'] ?? 'reply')))
            ->icon(fn (array $arguments) => match ($arguments['operation'] ?? '') {
                'claim' => 'heroicon-o-hand-raised', 'confirm' => 'heroicon-o-check', 'reject' => 'heroicon-o-x-mark',
                'cancel' => 'heroicon-o-no-symbol', 'request_information' => 'heroicon-o-question-mark-circle', default => 'heroicon-o-chat-bubble-left-right',
            })->color(fn (array $arguments) => in_array($arguments['operation'] ?? '', ['reject', 'cancel'], true) ? 'danger' : 'primary')
            ->requiresConfirmation()->modalDescription(trans('clubhouse_requests.action_confirmation'))
            ->schema(fn (array $arguments) => [
                Textarea::make('reply')->label(trans('clubhouse_requests.reply'))->maxLength(10000)->rows(4)
                    ->required(in_array($arguments['operation'] ?? '', ['reply', 'request_information', 'reject'], true)),
                Toggle::make('approveSpecialOpening')->label(trans('clubhouse_requests.approve_special_opening'))->live()
                    ->visible(($arguments['operation'] ?? '') === 'confirm' && ($this->selected['kind'] ?? '') === 'reservation' && ! ($this->selected['conflicts']['open'] ?? true)),
                TextInput::make('specialOpeningReason')->label(trans('clubhouse_requests.special_opening_reason'))->maxLength(500)
                    ->visible(fn (Get $get) => (bool) $get('approveSpecialOpening'))->required(fn (Get $get) => (bool) $get('approveSpecialOpening')),
            ])->action(function (array $arguments, array $data): void {
                $this->reply = $data['reply'] ?? '';
                $this->approveSpecialOpening = (bool) ($data['approveSpecialOpening'] ?? false);
                $this->specialOpeningReason = $data['specialOpeningReason'] ?? '';
                \App\ClubUnio\Resources\FormMutation::run($this, fn () => $this->operate($arguments['operation'] ?? ''));
            });
    }

    public function startRequest(): void
    {
        [$actor, $tenant] = $this->context();
        abort_unless(app(ClubhouseReservationAccess::class)->capabilities($actor, $tenant)['request_create'], 403);
        $this->resetValidation();
        $this->creating = true;
        $this->dispatch('open-modal', id: 'clubhouse-request-create-'.$this->getId());
    }

    public function closeCreate(): void
    {
        $this->creating = false;
        $this->dispatch('close-modal', id: 'clubhouse-request-create-'.$this->getId());
    }

    public function closeConfiguration(): void
    {
        $this->adminPanel = '';
        $this->dispatch('close-modal', id: 'clubhouse-request-config-'.$this->getId());
    }

    public function mount(int $tenantId, string $guard = 'clubunio'): void
    {
        abort_unless(in_array($guard, ['clubunio', 'portal'], true), 403);
        $this->tenantId = $tenantId;
        $this->guard = $guard;
        $this->actorId = (int) auth($guard)->id();
        $this->host = request()->getHost();
        if ($guard === 'clubunio') {
            $this->snapshot = request()->session()->get(app(ActiveTenant::class)->key(request()), []);
        }
        [$actor, $tenant] = $this->context();
        $this->requestKey = (string) Str::uuid();
        $this->date = Time::now(app(ClubhouseReservationService::class)->settings($tenant)['timezone'])->toDateString();
        if (app(ClubhouseReservationAccess::class)->allows($actor, $tenant, 'view')) {
            $this->filters['scope'] = 'all';
        }
        if (request()->filled('request')) {
            $this->openRequest((int) request()->query('request'));
        }
    }

    private function context(): array
    {
        $actor = auth($this->guard)->user()?->fresh();
        abort_unless($actor && (int) $actor->id === $this->actorId && request()->getHost() === $this->host, 403);
        $tenant = Tenant::findOrFail($this->tenantId);
        $bound = app(TenantDomainService::class)->resolve(request());
        abort_if($bound && ! $bound->is($tenant), 404);
        if ($this->guard === 'clubunio') {
            app(ActiveTenant::class)->assertSnapshot(request(), $this->snapshot);
        }
        app(ClubhouseReservationAccess::class)->enter($actor, $tenant);

        return [$actor, $tenant];
    }

    public function updatedFilters($value, string $key): void
    {
        if ($key !== 'page') {
            $this->filters['page'] = 1;
        }
    }

    public function page(int $delta): void
    {
        $this->context();
        $this->filters['page'] = max(1, (int) $this->filters['page'] + ($delta < 0 ? -1 : 1));
    }

    public function move(int $direction): void
    {
        $this->context();
        $anchor = Time::parse($this->date);
        $step = $direction < 0 ? -1 : 1;
        $this->date = ($this->viewMode === 'month' ? $anchor->addMonthsNoOverflow($step) : $anchor->addDays($step * 7))->toDateString();
    }

    public function openRequest(int $id): void
    {
        [$actor, $tenant] = $this->context();
        $this->selected = app(ClubhouseRequestService::class)->show($actor, $tenant, $id);
        $this->reply = '';
        $this->approveSpecialOpening = false;
        $this->specialOpeningReason = '';
        $this->dispatch('open-modal', id: 'clubhouse-request-detail-'.$this->getId());
    }

    public function closeRequest(): void
    {
        $this->selected = null;
        $this->resetValidation();
        $this->dispatch('close-modal', id: 'clubhouse-request-detail-'.$this->getId());
    }

    private function localDates(array $data): array
    {
        [, $tenant] = $this->context();
        $zone = app(ClubhouseReservationService::class)->settings($tenant)['timezone'];
        if (($data['kind'] ?? null) === 'inquiry' && empty($data['starts_at']) && empty($data['ends_at'])) {
            $data['starts_at'] = $data['ends_at'] = null;
            return $data;
        }
        Validator::make($data, ['starts_at' => 'required|date_format:Y-m-d\TH:i', 'ends_at' => 'required|date_format:Y-m-d\TH:i'])->validate();
        foreach (['starts_at', 'ends_at'] as $key) {
            $time = Time::createFromFormat('!Y-m-d\TH:i', $data[$key], $zone);
            if ($time->format('Y-m-d\TH:i') !== $data[$key]) {
                app(ClubhouseReservationService::class)->invalid($key, 'invalid_local_time');
            }
            $data[$key] = $time->toIso8601String();
        }

        return $data;
    }

    public function createRequest(): void
    {
        [$actor, $tenant] = $this->context();
        $record = app(ClubhouseRequestService::class)->create($actor, $tenant,
            $this->localDates($this->draft) + ['request_key' => $this->requestKey]);
        $this->creating = false;
        $this->dispatch('close-modal', id: 'clubhouse-request-create-'.$this->getId());
        $this->requestKey = (string) Str::uuid();
        $this->openRequest($record['id']);
    }

    public function operate(string $operation): void
    {
        [$actor, $tenant] = $this->context();
        abort_unless($this->selected, 404);
        $this->selected = app(ClubhouseRequestService::class)->action($actor, $tenant, $this->selected['id'], $operation,
            ['revision' => $this->selected['revision'], 'reply' => $this->reply ?: null,
                'approve_special_opening' => $this->approveSpecialOpening, 'special_opening_reason' => $this->specialOpeningReason ?: null]);
        $this->reply = '';
    }

    public function configure(string $panel, ?int $id = null): void
    {
        [$actor, $tenant] = $this->context();
        app(ClubhouseReservationAccess::class)->administrator($actor, $tenant);
        abort_unless(in_array($panel, ['resources', 'settings', 'blocks'], true), 404);
        $service = app(ClubhouseReservationService::class);
        $this->resetValidation();
        $this->adminPanel = $panel;
        $row = $id ? (array) $service->table($tenant, $panel)->where('id', $id)->firstOrFail() : [];
        if ($panel === 'settings') {
            $this->settingsForm = $service->settings($tenant);
        } elseif ($panel === 'resources') {
            $this->resourceForm = $row ?: ['id' => null, 'revision' => 0, 'name_de' => '', 'name_en' => '', 'capacity' => 1, 'exclusive' => true, 'active' => true, 'requestable' => true];
        } else {
            foreach (['starts_at', 'ends_at'] as $key) {
                if (isset($row[$key])) {
                    $row[$key] = Time::parse($row[$key])->tz($service->settings($tenant)['timezone'])->format('Y-m-d\TH:i');
                }
            }
            $this->blockForm = $row ?: ['id' => null, 'revision' => 0, 'resource_id' => '', 'starts_at' => '', 'ends_at' => '', 'reason' => '', 'active' => true];
        }
        $this->dispatch('open-modal', id: 'clubhouse-request-config-'.$this->getId());
    }

    public function saveConfiguration(): void
    {
        [$actor, $tenant] = $this->context();
        $service = app(ClubhouseReservationService::class);
        app(ClubhouseReservationAccess::class)->administrator($actor, $tenant);
        match ($this->adminPanel) {
            'settings' => $service->saveSettings($actor, $tenant, $this->settingsForm),
            'resources' => $service->saveResource($actor, $tenant, $this->resourceForm['id'] ?? null, $this->resourceForm),
            'blocks' => $service->saveBlock($actor, $tenant, $this->blockForm['id'] ?? null, $this->localDates($this->blockForm)),
            default => abort(404),
        };
        $this->closeConfiguration();
    }

    public function render()
    {
        [$actor, $tenant] = $this->context();
        Validator::make(['view' => $this->viewMode, 'date' => $this->date], ['view' => 'required|in:list,week,month', 'date' => 'required|date_format:Y-m-d'])->validate();
        $service = app(ClubhouseRequestService::class);
        $resources = app(ClubhouseReservationService::class)->resources($actor, $tenant);
        $listing = $service->listing($actor, $tenant, $this->filters);
        $days = [];
        if ($this->viewMode !== 'list') {
            $anchor = Time::parse($this->date);
            $start = $this->viewMode === 'month' ? $anchor->startOfMonth()->startOfWeek() : $anchor->startOfWeek();
            $end = $this->viewMode === 'month' ? $anchor->endOfMonth()->endOfWeek() : $start->addDays(6);
            $days = $service->calendar($actor, $tenant, $start->toDateString(), $end->toDateString(), $this->filters);
        }
        if ($this->selected) {
            $this->selected = $service->show($actor, $tenant, $this->selected['id']);
        }
        $blocks = $resources['resource_admin'] ? app(ClubhouseReservationService::class)->table($tenant, 'blocks')->orderByDesc('id')->limit(200)->get() : collect();

        return view('clubunio.clubhouse.requests', compact('resources', 'listing', 'days', 'blocks'));
    }
}
