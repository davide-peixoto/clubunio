@if(config('clubunio-web-sso.enabled') && (auth('clubunio')->check() || auth('portal')->check() || auth('platform')->check()))
<script src="{{ asset('js/clubunio-session-activity.js') }}?v=1" data-activity-url="{{ route('clubunio.auth.activity', [], false) }}" data-csrf="{{ csrf_token() }}" defer></script>
@endif
