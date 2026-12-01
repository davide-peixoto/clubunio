<x-filament::modal id="contribution-decision" width="3xl" :close-by-clicking-away="false">
    <x-slot name="heading">{{ trans('contribution_decisions.title') }}</x-slot>
    @if($decisionContext)
        <form wire:submit="applyDecision" class="min-w-0 space-y-5">
            @if($errors->any())
                <div role="alert" class="space-y-1 break-words">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
            @endif
            @if($decision)
                <dl class="grid min-w-0 gap-3 sm:grid-cols-2">
                    <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.member') }}</dt><dd class="break-words font-medium">{{ $decision['member'] }}</dd></div>
                    <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.season') }}</dt><dd class="break-words">{{ $decision['season'] }}</dd></div>
                </dl>
                @if(!empty($decision['pending_operation']))
                    <div role="status" class="min-w-0 space-y-1 break-words">
                        <p class="font-medium">{{ trans('contribution_decisions.pending_adjustment') }}</p>
                        <p>{{ trans('contribution_decisions.pending_state_'.$decision['pending_operation']['state']) }}</p>
                    </div>
                @endif
                <div class="min-w-0 space-y-2">
                    <h3 class="font-medium">{{ trans('contribution_decisions.teams') }}</h3>
                    <ul class="list-inside list-disc break-words">@foreach($decision['teams'] as $team)<li>{{ $team['label'] }}@if(isset($team['price_label'])) / {{ $team['price_label'] }}@endif @if(isset($team['gross_cents'])) / CHF {{ number_format($team['gross_cents'] / 100, 2, '.', "'") }}@endif</li>@endforeach</ul>
                    @if($decision['team_mode'] && count($decision['teams']) > 0)
                        <label for="contribution-primary-team" class="block text-sm font-medium">{{ trans('contribution_decisions.primary_team') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="contribution-primary-team" wire:model.live="primaryTeamId" :disabled="!empty($decision['pending_operation'])" wire:loading.attr="disabled" wire:target="applyDecision,reconcileDecision,primaryTeamId,refreshDecision">
                                <option value="">{{ trans('contribution_decisions.choose_primary_team') }}</option>
                                @foreach($decision['teams'] as $team)<option value="{{ $team['id'] }}">{{ $team['label'] }}@if(isset($team['price_label'])) / {{ $team['price_label'] }}@endif @if(isset($team['gross_cents'])) / CHF {{ number_format($team['gross_cents'] / 100, 2, '.', "'") }}@endif</option>@endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    @endif
                </div>
                @if($decision['error'])<p role="alert" class="break-words text-sm text-danger-600 dark:text-danger-400">{{ $decision['error'] }}</p>@endif
                @if($decision['exceptions'])
                    <div class="min-w-0 space-y-1"><h3 class="font-medium">{{ trans('contribution_decisions.exceptions') }}</h3><ul class="list-inside list-disc break-words">@foreach($decision['exceptions'] as $exception)<li>{{ trans($exception) }}</li>@endforeach</ul></div>
                @endif
                @if($decision['calculation'])
                    <dl><dt class="text-sm">{{ trans('contribution_decisions.price') }}</dt><dd class="break-words">{{ $decision['calculation']['price'] }}</dd></dl>
                @endif
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    @foreach(['existing', 'proposed'] as $column)
                        @php($amounts = $column === 'existing' ? $decision['existing'] : $decision['calculation'])
                        <section class="min-w-0 space-y-2" aria-label="{{ trans('contribution_decisions.'.$column) }}">
                            <h3 class="font-semibold">{{ trans('contribution_decisions.'.$column) }}</h3>
                            @if($amounts)
                                <dl class="space-y-1">
                                    @foreach(['gross', 'discount', 'net'] as $amount)
                                        <div class="flex min-w-0 flex-wrap justify-between gap-x-3"><dt>{{ trans('contribution_decisions.'.$amount) }}</dt><dd class="font-medium">@if(is_int($amounts[$amount.'_cents'] ?? null))CHF {{ number_format($amounts[$amount.'_cents'] / 100, 2, '.', "'") }}@else{{ trans('contribution_decisions.unavailable') }}@endif</dd></div>
                                    @endforeach
                                </dl>
                            @else<p>{{ trans('contribution_decisions.unavailable') }}</p>@endif
                        </section>
                    @endforeach
                </div>
                @if($decision['delta_cents'] !== null)
                    <dl><div class="flex flex-wrap justify-between gap-3 border-t border-gray-200 pt-3 dark:border-white/10"><dt class="font-medium">{{ trans('contribution_decisions.delta') }}</dt><dd class="font-semibold">CHF {{ $decision['delta_cents'] > 0 ? '+' : '' }}{{ number_format($decision['delta_cents'] / 100, 2, '.', "'") }}</dd></div></dl>
                @endif
                @if($decision['existing'])
                    <dl class="grid min-w-0 gap-3 sm:grid-cols-2">
                        <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.workflow') }}</dt><dd class="break-words">{{ trans('contribution_decisions.workflow_'.($decision['existing']['workflow'] ?? 'unknown')) }}</dd></div>
                        <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.bexio') }}</dt><dd class="break-words">{{ $decision['existing']['bexio_id'] ?? trans('contribution_decisions.no_bexio') }}</dd></div>
                        <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.editability') }}</dt><dd class="break-words">{{ trans($decision['adjustment']['reason']) }}</dd></div>
                        <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.source') }}</dt><dd class="break-words">{{ trans('contribution_decisions.source_'.$decision['adjustment']['source']) }}</dd></div>
                        @if(($decision['adjustment']['source'] === 'bexio' || !empty($decision['existing']['bexio_id'])) && array_key_exists('provider_editable', $decision['adjustment']))
                            <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.provider_editability') }}</dt><dd>{{ trans('contribution_decisions.'.($decision['adjustment']['provider_editable'] === null ? 'provider_unknown' : ($decision['adjustment']['provider_editable'] ? 'yes' : 'no'))) }}</dd></div>
                        @endif
                        @if(($decision['adjustment']['source'] === 'bexio' || !empty($decision['existing']['bexio_id'])) && isset($decision['adjustment']['provider_status']))
                            <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.provider_status') }}</dt><dd>{{ $decision['adjustment']['provider_status'] }}</dd></div>
                        @endif
                        @if(($decision['adjustment']['source'] === 'bexio' || !empty($decision['existing']['bexio_id'])) && !empty($decision['adjustment']['provider_reason']))
                            <div class="min-w-0"><dt class="text-sm">{{ trans('contribution_decisions.provider_reason') }}</dt><dd class="break-words">{{ trans($decision['adjustment']['provider_reason']) }}</dd></div>
                        @endif
                    </dl>
                @endif
                @if($decision['allowed_choices'] && empty($decision['pending_operation']))
                    <fieldset class="space-y-2">
                        <legend class="font-semibold">{{ trans('contribution_decisions.decision') }}</legend>
                        @foreach($decision['allowed_choices'] as $choice)
                            <label class="flex min-w-0 items-start gap-3"><input class="fi-radio-input mt-1" type="radio" name="contribution-decision-choice" wire:model.live="decisionChoice" value="{{ $choice }}" @disabled(!$this->canChooseDecision($choice)) wire:loading.attr="disabled" wire:target="applyDecision,primaryTeamId,refreshDecision"><span class="min-w-0 break-words">{{ trans('contribution_decisions.choice_'.$choice) }}</span></label>
                        @endforeach
                    </fieldset>
                    <label class="flex min-w-0 items-start gap-3"><input class="fi-checkbox-input mt-1" type="checkbox" wire:model.live="decisionConfirmed" @disabled(!$this->canChooseDecision($decisionChoice)) wire:loading.attr="disabled" wire:target="applyDecision,primaryTeamId,refreshDecision"><span class="min-w-0 break-words">{{ trans('contribution_decisions.confirmation') }}</span></label>
                @endif
            @endif
            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-filament::button type="button" color="gray" icon="heroicon-o-x-mark" wire:click="closeDecision" wire:loading.attr="disabled" wire:target="applyDecision,reconcileDecision">{{ trans('contribution_decisions.close') }}</x-filament::button>
                <x-filament::icon-button type="button" color="gray" icon="heroicon-o-arrow-path" wire:click="refreshDecision" wire:loading.attr="disabled" :label="trans('contribution_decisions.refresh')" :tooltip="trans('contribution_decisions.refresh')" />
                @if($this->canReconcileDecision())
                    <x-filament::button type="button" icon="heroicon-o-arrow-path" wire:click="reconcileDecision" wire:target="reconcileDecision" wire:loading.attr="disabled" wire:confirm="{{ trans('contribution_decisions.reconcile_confirmation') }}">{{ trans('contribution_decisions.reconcile') }}</x-filament::button>
                @endif
                @if($decision && $decision['allowed_choices'] && empty($decision['pending_operation']))
                    <x-filament::button type="submit" icon="heroicon-o-check" wire:target="applyDecision" wire:loading.attr="disabled" :disabled="!$this->canApplyDecision()">{{ trans('contribution_decisions.confirm') }}</x-filament::button>
                @endif
            </div>
        </form>
    @endif
</x-filament::modal>
