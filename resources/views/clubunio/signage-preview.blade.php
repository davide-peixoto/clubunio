<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/clubunio-signage.css') }}?v=67">
    <script src="{{ asset('js/clubunio-signage.js') }}?v=66" defer></script>
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse-signage.css') }}?v=3">
    <script src="{{ asset('js/clubunio-clubhouse-signage.js') }}?v=1" defer></script>
    <div class="sg-preview-controls">
        <label>{{ trans('clubhouse_signage.mode') }} <select wire:model.live="displayMode"><option value="sports">{{ trans('clubhouse_signage.sports') }}</option><option value="clubhouse">{{ trans('clubhouse_signage.title') }}</option></select></label>
        @if($displayMode === 'clubhouse' && $canPreviewDrafts)<label><input type="checkbox" wire:model.live="previewDrafts"> {{ trans('clubhouse_signage.preview_drafts') }}</label>@endif
        <label><input type="checkbox" wire:model.live="followToday"> {{ __('Heute') }}</label>
        <label>{{ __('Datum') }} <input type="date" wire:model.live="date" required></label>
        <label>{{ __('Vorschauperiode') }} <select wire:model.live="periodId"><option value="">{{ __('Aktiver Trainingsplan:') }} {{ $activePlan }}</option>@foreach($periods as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
    </div>
    @if(!empty($selectionError))<p role="alert">{{ $selectionError }}</p>@endif
    <div class="sg-preview" wire:poll.60s="refreshDisplay">
        @if($clubhouse)
            @include('clubunio.clubhouse.signage-board')
        @elseif($displayMode === 'sports')
            @include('clubunio.signage-board', ['publicDisplay'=>false])
        @endif
    </div>
</x-filament-panels::page>

