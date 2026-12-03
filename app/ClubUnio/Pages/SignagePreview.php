<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Resources\FormMutation;
use App\ClubUnio\Resources\TrainingSlotResource;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\SignageBrandService;
use App\ClubUnio\Services\SignageFeedService;
use App\ClubUnio\Services\SignageService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;

class SignagePreview extends Page
{
    use LocalizedTitle;
    protected function getHeaderActions(): array
    {
        return [$this->clubhouseSettingsAction(), Action::make('publicDisplay')->label('Öffentliche Signage')->icon('heroicon-o-arrow-top-right-on-square')
            ->url(fn () => route('clubunio.public.signage', ['tenant' => Filament::getTenant()->slug] + ($this->displayMode === 'clubhouse' ? ['mode'=>'clubhouse','locale'=>app()->getLocale()] : [])))->openUrlInNewTab(),
            Action::make('design')->label('Vereinsdesign')->icon('heroicon-o-swatch')
                ->visible(fn () => BexioConnectionService::canManage(Filament::auth()->user(), Filament::getTenant()))
                ->fillForm(function () {
                    $data = app(SignageBrandService::class)->read(Filament::getTenant());
                    unset($data['period_id']);

                    return $data + ['version' => app(SignageBrandService::class)->version(Filament::getTenant())];
                })
                ->schema([ColorPicker::make('color')->label('Vereinsfarbe')->required(), TextInput::make('title')->label('Vereinsname im Display')->required()->maxLength(100),
                    TextInput::make('logo')->label('Logo-Bildadresse')->required()->maxLength(2048),
                    Hidden::make('version')->required()])
                ->action(function (array $data) {
                    FormMutation::run($this, fn () => app(SignageBrandService::class)->save(Filament::auth()->user(), Filament::getTenant(), $data));
                    $this->brandValues = null;
                    Notification::make()->title(__('Vereinsdesign gespeichert'))->success()->send();
                }),
            Action::make('checkInstagram')->label('Instagram prüfen')->icon('heroicon-o-check-circle')
                ->visible(fn () => BexioConnectionService::canManage(Filament::auth()->user(), Filament::getTenant()))
                ->action(function () {
                    $result = app(SignageFeedService::class)->verifyInstagram(Filament::auth()->user(), Filament::getTenant());
                    $notice = Notification::make()->title($result['state'] === 'ready' ? __('Instagram-Verbindung geprüft') : __('Instagram-Verbindung nicht verfügbar'))
                        ->body($result['state'] === 'ready' ? __(':count Beiträge verfügbar.', ['count' => $result['item_count']]) : __('Zugang prüfen. Referenz: :reference', ['reference' => $result['reference']]));
                    if ($result['state'] === 'ready') {
                        $notice->success();
                    } else {
                        $notice->warning();
                    }
                    $notice->send();
                })];
    }

    protected string $view = 'clubunio.signage-preview';

    protected static ?string $title = 'Signage-Vorschau';

    public string $date = '';

    public ?string $periodId = null;

    public bool $followToday = true;

    #[\Livewire\Attributes\Url]
    public string $displayMode = 'sports';

    #[\Livewire\Attributes\Url]
    public bool $previewDrafts = false;

    public function clubhouseSettingsAction(): Action
    {
        return Action::make('clubhouseSettings')->label(trans('clubhouse_signage.settings'))->icon('heroicon-o-tv')
            ->visible(fn () => app(\App\ClubUnio\Services\ClubhouseAccess::class)->allows(Filament::auth()->user(),Filament::getTenant(),'menus.publish'))
            ->fillForm(fn () => app(\App\ClubUnio\Services\ClubhouseSignage::class)->settings(Filament::getTenant())
                + ['version'=>app(\App\ClubUnio\Services\ClubhouseSignage::class)->version(Filament::getTenant())])
            ->schema([
                Hidden::make('version'),
                \Filament\Forms\Components\Toggle::make('enabled')->label(trans('clubhouse_signage.enabled'))->helperText(trans('clubhouse_signage.publish_hint')),
                \Filament\Forms\Components\Select::make('featured')->label(trans('clubhouse_signage.featured'))->searchable()
                    ->options(fn () => app(\App\ClubUnio\Services\ClubhouseSignage::class)->featuredChoices(Filament::auth()->user(),Filament::getTenant())),
                TextInput::make('image')->label(trans('clubhouse_signage.image'))->maxLength(2048)->helperText(trans('clubhouse_signage.safe_image')),
                \Filament\Forms\Components\Repeater::make('sponsors')->label(trans('clubhouse_signage.sponsors'))->default([])->maxItems(100)
                    ->addActionLabel(trans('clubhouse_signage.add_sponsor'))->schema([
                        TextInput::make('name')->label(trans('clubhouse_signage.sponsor_name'))->required()->maxLength(100),
                        TextInput::make('logo')->label(trans('clubhouse_signage.sponsor_logo'))->required()->maxLength(2048),
                        \Filament\Forms\Components\DatePicker::make('starts_on')->label(trans('clubhouse.valid_from')),
                        \Filament\Forms\Components\DatePicker::make('ends_on')->label(trans('clubhouse.valid_until')),
                    ]),
            ])->action(function(array $data){
                FormMutation::run($this, fn () => app(\App\ClubUnio\Services\ClubhouseSignage::class)->save(Filament::auth()->user(),Filament::getTenant(),$data));
                Notification::make()->title(trans('clubhouse.saved'))->success()->send();
            });
    }

    private ?array $periodChoices = null;

    private ?array $brandValues = null;

    private function periods(): array
    {
        return $this->periodChoices ??= TrainingSlotResource::choices('period');
    }

    private function brand(): array
    {
        return $this->brandValues ??= app(SignageBrandService::class)->read(Filament::getTenant());
    }

    public function updatedDate(): void
    {
        $this->followToday = false;
    }

    public function updatedFollowToday(): void
    {
        $this->refreshDisplay();
    }

    public function refreshDisplay(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->followToday) {
            $this->date = now('Europe/Zurich')->toDateString();
        }
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Anlagen und Spielbetrieb';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-tv';
    }

    public static function canAccess(): bool
    {
        return \App\ClubUnio\Resources\ProfileUi::allows('signage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->date = now('Europe/Zurich')->toDateString();
        $this->periodId = null;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        try {
            $data = app(SignageService::class)->preview(Filament::auth()->user(), Filament::getTenant(), ['date' => $this->date, 'period_id' => $this->periodId]);
        } catch (ValidationException $e) {
            $data = ['competitions' => collect(), 'clubs' => collect(), 'notices' => collect(), 'fields' => collect(), 'trainings' => collect(), 'selectionError' => __('Bitte ein gültiges Datum und eine verfügbare Trainingsperiode auswählen.')];
        }

        $periods = $this->periods();
        $active = app(\App\ClubUnio\Services\ActiveTrainingPlan::class)->period(Filament::getTenant());

        abort_unless(in_array($this->displayMode,['sports','clubhouse'],true),422);
        $canPreviewDrafts = app(\App\ClubUnio\Services\ClubhouseAccess::class)->allows(Filament::auth()->user(),Filament::getTenant(),'menus.write');
        $clubhouse = $this->displayMode === 'clubhouse' && empty($data['selectionError'])
            ? app(\App\ClubUnio\Services\ClubhouseSignage::class)->display(Filament::getTenant(),$this->date,Filament::auth()->user(),$this->previewDrafts) : null;
        return $data + compact('clubhouse','canPreviewDrafts') + ['periods' => $periods, 'tenant' => Filament::getTenant(), 'brand' => $this->brand(),
            'activePlan' => $active ? ($periods[$active->id] ?? $active->name) : __('Nicht festgelegt')];
    }
}
