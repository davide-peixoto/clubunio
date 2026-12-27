<div class="platform-actions">
<a class="secondary" href="{{ route('clubunio.platform.erp-master',$club->id) }}" aria-label="{{ __('erp_panel.manage',['name'=>$club->name]) }}">@svg('heroicon-o-building-office') {{ __('erp_panel.title') }}</a>
@if(\App\ClubUnio\Http\PlatformErp::launchable((int)$club->id,(int)$actor->id))
@include('clubunio.platform.erp-launch')
@endif
</div>
