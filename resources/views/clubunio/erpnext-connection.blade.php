<x-filament-panels::page>
    <x-filament::section>
        <p>{{ $description }}</p>
        @if ($stagePilotOpen)
            <a class="mt-2 inline-block underline" href="{{ route('clubunio.stage.erpnext-pilot.open') }}" target="_blank" rel="noopener noreferrer">
                {{ trans('erpnext.open_stage_pilot') }}
            </a>
        @endif
        @if ($origin)
            <p class="mt-2">{{ $origin }}</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
