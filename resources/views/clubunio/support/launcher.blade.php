@if(config('clubunio-support.enabled') && !request()->routeIs('clubunio.platform.support*', 'clubunio.support.*'))
    @php
        $supportTenant = $supportTenant ?? \Filament\Facades\Filament::getTenant();
        $supportTarget = ($supportPlatform ?? false)
            ? route('clubunio.platform.support')
            : ($supportTenant ? route('clubunio.support.center', ['club' => $supportTenant->id]) : null);
        $supportLink = $supportTarget ? app(\App\ClubUnio\Services\SupportModuleContext::class)->link($supportTarget) : null;
    @endphp
    @if($supportLink)
        <script src="{{ asset('js/clubunio-help-widget.js').'?v=workspace-2' }}"
            data-close-label="{{ trans('support.close_panel') }}"
            data-support-url="{{ $supportLink['url'] }}"
            data-support-label="{{ $supportLink['label'] }}"></script>
    @endif
@endif
