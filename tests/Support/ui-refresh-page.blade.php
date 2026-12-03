<div>
    <h1>{{ $this->getTitle() }}</h1>
    <span>{{ $this->getRecord()->label }}</span>
    <span data-total>{{ $this->getRecord()->lines_sum_amount ?? 0 }}</span>
    @if ($this->getSchema('infolist')->getComponents())
        {{ $this->getSchema('infolist') }}
    @else
        {{ $this->form }}
    @endif
    <x-filament-actions::modals />
</div>
