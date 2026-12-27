@extends('clubunio.platform.layout')
@section('content')
<section class="platform-section">
<span class="platform-eyebrow">{{ __('global_erp.admin') }}</span>
<h1>{{ __('global_erp.title') }}</h1>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($current)
<section class="platform-section cu-platform-card" role="status">
<h2>{{ __('global_erp.mode') }} · {{ $current['name'] }}</h2>
<p>{{ __('global_erp.until',['time'=>gmdate('H:i:s',$current['until'])]) }}</p>
@php($activeSite=\App\ClubUnio\Http\GlobalErp::site($current['tenant'],$actor->id))
<div class="platform-actions">
<a class="secondary" href="{{ route('clubunio.platform.erp-master',$current['tenant']) }}">{{ __('global_erp.edit') }}</a>
@if($activeSite && $activeSite[1]===$current['site'])
<a class="primary" target="_blank" rel="noopener noreferrer" href="{{ $activeSite[0] }}/api/method/clubunio_accounting.sso.start">{{ __('global_erp.open') }}</a>
@endif
<form method="post" action="{{ route('clubunio.platform.erp-master',$current['tenant']) }}">@csrf
<input type="hidden" name="tenant" value="{{ $current['tenant'] }}">
<input type="hidden" name="version" value="{{ $current['version'] }}">
<button class="secondary" name="support_op" value="support_end">{{ __('global_erp.end') }}</button>
</form>
</div></section>
@endif
<div class="cu-platform-club-grid">
@foreach($rows as $club)
@php($ready=\App\ClubUnio\Http\GlobalErp::site($club->id,$actor->id))
<section class="platform-section cu-platform-card">
<h2>{{ $club->name }}</h2>
<a class="secondary" href="{{ route('clubunio.platform.erp-master',$club->id) }}">{{ __('global_erp.manage') }}</a>
@if(!$ready)<p>{{ __('global_erp.closed') }}</p>
@elseif(!$current)
<form method="post" action="{{ route('clubunio.platform.erp-master',$club->id) }}">@csrf
<input type="hidden" name="tenant" value="{{ $club->id }}">
<label>{{ __('global_erp.reason') }}<textarea required minlength="10" maxlength="300" name="reason"></textarea></label>
<label><input type="checkbox" name="confirm" value="1" required> {{ __('global_erp.confirm') }}</label>
<button class="primary" name="support_op" value="support_start">{{ __('global_erp.start') }}</button>
</form>
@endif
</section>
@endforeach
</div>
{{ $rows->links() }}
<h2>{{ __('global_erp.audit') }}</h2>
@foreach($events as $event)
<p>{{ $event['time'] }} · {{ $event['name'] }} · #{{ $event['actor'] }} · {{ __('global_erp.'.$event['event']) }} · {{ $event['reason']??'' }} · {{ __('global_erp.until',['time'=>gmdate('H:i:s',$event['until'])]) }}</p>
@endforeach
</section>
@endsection
