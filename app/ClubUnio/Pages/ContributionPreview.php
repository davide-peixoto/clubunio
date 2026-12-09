<?php

namespace App\ClubUnio\Pages;

use App\ClubUnio\Models\Season;
use App\ClubUnio\Resources\ContributionBasisActions;
use App\ClubUnio\Resources\InvoiceResource;
use App\ClubUnio\Resources\MemberResource;
use App\ClubUnio\Resources\ProfileUi;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\ContributionBatchService;
use App\ClubUnio\Services\ContributionDecisionService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ContributionPreview extends Page
{
    use LocalizedTitle;

    protected string $view = 'clubunio.contribution-preview';

    protected static ?string $title = 'Beitragsberechnung';

    #[Locked]
    public array $calculation = [];

    #[Locked]
    public array $batch = [];

    #[Locked]
    public array $batchResults = [];

    #[Locked]
    public array $decision = [];

    #[Locked]
    public array $decisionContext = [];

    public string $primaryTeamId = '';

    public string $decisionChoice = '';

    public bool $decisionConfirmed = false;

    public function nextBatch(): void
    {
        abort_unless(static::canAccess() && ! empty($this->batch['next']), 403);
        $this->batch = app(ContributionBatchService::class)->preview(Filament::auth()->user(), Filament::getTenant(), $this->batch['season_id'], $this->batch['next']);
        $this->batchResults = [];
    }

    public function createBatch(): void
    {
        // Retain the endpoint for old clients, never bypass individual decisions.
        abort(403);
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finanzen';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-calculator';
    }

    public static function canAccess(): bool
    {
        return ProfileUi::allows('contributions');
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('calculate')->label(trans('contribution_decisions.calculate'))->modalSubmitActionLabel(trans('contribution_decisions.calculate_submit'))->icon('heroicon-o-calculator')->schema([
            MemberResource::memberSelect('member_id')->label(trans('contribution_decisions.member'))->required(),
            Select::make('season_id')->label(trans('contribution_decisions.season'))->required()->searchable()->options(fn () => Season::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderByDesc('name')->pluck('name', 'id')),
        ])->action(function (array $data) {
            $this->openDecision((int) $data['member_id'], (int) $data['season_id']);
        }), Action::make('seasonRun')->label(trans('contribution_decisions.season_run'))->icon('heroicon-o-queue-list')->modalSubmitActionLabel(trans('contribution_decisions.load_preview'))
            ->schema([Select::make('season_id')->label(trans('contribution_decisions.season'))->required()->searchable()->options(fn () => Season::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderByDesc('name')->pluck('name', 'id'))])
            ->action(function (array $data) {
                $this->batchResults = [];
                $this->batch = app(ContributionBatchService::class)->preview(Filament::auth()->user(), Filament::getTenant(), (int) $data['season_id']);
            }), \App\ClubUnio\Resources\AdmissionContributionActions::policy(), ...ContributionBasisActions::make()];
    }

    public function createDraft(): void
    {
        app(BackofficeReadContext::class)->withoutSnapshot(function () {
            abort_unless($this->canChooseDecision('create') && $this->decisionChoice === 'create', 403);
            $this->applyDecision();
        });
    }

    public function openDecision(int $memberId, int $seasonId): void
    {
        abort_unless(static::canAccess(), 403);
        $this->closeDecision();
        $this->decisionContext = ['member_id' => $memberId, 'season_id' => $seasonId,
            'tenant_id' => (int) Filament::getTenant()->id, 'actor_id' => (int) Filament::auth()->id()];
        $this->refreshDecision();
        $this->dispatch('open-modal', id: 'contribution-decision');
    }

    public function closeDecision(): void
    {
        $this->decision = $this->decisionContext = $this->calculation = [];
        $this->primaryTeamId = $this->decisionChoice = '';
        $this->decisionConfirmed = false;
        $this->resetValidation();
        $this->dispatch('close-modal', id: 'contribution-decision');
    }

    private function assertDecisionContext(): void
    {
        abort_unless(static::canAccess() && $this->decisionContext
            && (int) Filament::getTenant()?->id === $this->decisionContext['tenant_id']
            && (int) Filament::auth()->id() === $this->decisionContext['actor_id'], 403);
    }

    public function updatedPrimaryTeamId(): void
    {
        $this->refreshDecision();
    }

    public function updatedDecisionChoice(): void
    {
        $this->decisionConfirmed = false;
        $this->resetValidation('decisionConfirmed');
    }

    public function refreshDecision(): void
    {
        $this->assertDecisionContext();
        $this->decisionConfirmed = false;
        $this->decisionChoice = '';
        $this->decision = $this->calculation = [];
        $this->resetValidation();
        if ($this->primaryTeamId !== '' && ! preg_match('/^[1-9][0-9]*$/D', $this->primaryTeamId)) {
            throw ValidationException::withMessages(['primaryTeamId' => trans('contribution_decisions.invalid_team')]);
        }
        $this->decision = app(ContributionDecisionService::class)->preview(Filament::auth()->user(), Filament::getTenant(),
            $this->decisionContext['member_id'], $this->decisionContext['season_id'],
            $this->primaryTeamId === '' ? null : (int) $this->primaryTeamId);
        unset($this->decision['adjustment']['remote_status_version']);
        $this->primaryTeamId = isset($this->decision['primary_team_id']) ? (string) $this->decision['primary_team_id'] : '';
        $this->calculation = $this->decision['calculation'] ?? [];
        $default = ! empty($this->decision['existing']) ? 'keep' : 'create';
        $this->decisionChoice = in_array($default, $this->decision['allowed_choices'], true) ? $default : '';
    }

    public function canChooseDecision(string $choice): bool
    {
        if (! empty($this->decision['pending_operation']) || ! in_array($choice, ['create', 'keep', 'adjust'], true)) {
            return false;
        }
        $function = $choice === 'create' ? 'create' : 'update';

        return static::canAccess() && ProfileUi::allows('contributions', $function) && ProfileUi::allows('invoices', $function);
    }

    public function canApplyDecision(): bool
    {
        return $this->decisionConfirmed && $this->decision
            && in_array($this->decisionChoice, $this->decision['allowed_choices'], true)
            && $this->canChooseDecision($this->decisionChoice);
    }

    public function applyDecision(): void
    {
        app(BackofficeReadContext::class)->withoutSnapshot(function () {
            $this->assertDecisionContext();
            if (! $this->decision) {
                throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.no_decision')]);
            }
            if (! empty($this->decision['pending_operation'])) {
                $this->decisionConfirmed = false;
                throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.pending_adjustment')]);
            }
            if (! in_array($this->decisionChoice, $this->decision['allowed_choices'], true)) {
                throw ValidationException::withMessages(['decisionChoice' => trans('contribution_decisions.invalid_choice')]);
            }
            abort_unless($this->canChooseDecision($this->decisionChoice), 403);
            if ($this->primaryTeamId !== (isset($this->decision['primary_team_id']) ? (string) $this->decision['primary_team_id'] : '')) {
                $this->decisionConfirmed = false;
                throw ValidationException::withMessages(['primaryTeamId' => trans('contribution_decisions.conflict')]);
            }
            if (! $this->decisionConfirmed) {
                throw ValidationException::withMessages(['decisionConfirmed' => trans('contribution_decisions.required_confirmation')]);
            }
            // Use only server preview data, never editable client amounts or an unpreviewed primary.
            try {
                $invoice = app(ContributionDecisionService::class)->apply(Filament::auth()->user(), Filament::getTenant(),
                    $this->decisionContext['member_id'], $this->decisionContext['season_id'], $this->decision['primary_team_id'],
                    $this->decisionChoice, $this->decision['fingerprint']);
            } catch (ValidationException $error) {
                $this->decisionConfirmed = false;
                throw $error;
            }
            $this->closeDecision();
            $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
        });
    }

    public function canReconcileDecision(): bool
    {
        return ! empty($this->decision['pending_operation']['can_reconcile']) && static::canAccess()
            && ProfileUi::allows('contributions', 'update') && ProfileUi::allows('invoices', 'update')
            && ProfileUi::allows('bexio', 'sync') && ProfileUi::allows('invoices', 'send');
    }

    public function reconcileDecision(): void
    {
        app(BackofficeReadContext::class)->withoutSnapshot(function () {
            $this->assertDecisionContext();
            abort_unless($this->canReconcileDecision(), 403);
            $this->decisionConfirmed = false;
            $this->resetValidation();
            app(ContributionDecisionService::class)->reconcile(Filament::auth()->user(), Filament::getTenant(),
                $this->decisionContext['member_id'], $this->decisionContext['season_id']);
            // Finalization may persist the original operation's primary, not this dialog's proposal.
            $this->primaryTeamId = '';
            $this->refreshDecision();
        });
    }
}
