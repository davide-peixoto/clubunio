@if(\App\ClubUnio\Http\OwnerDesk::visible(request(),$actor))
<a @if($hero ?? false) class="primary" @endif href="{{ route('clubunio.platform.erpnext',['owner_desk'=>1]) }}" target="_blank" rel="noopener noreferrer nofollow">@svg('heroicon-o-arrow-top-right-on-square')<span>{{ __('owner_desk.open') }}</span></a>
@endif
