<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trans('clubhouse_public.title') }} · {{ $tenant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse-requests.css') }}?v=1">
    @include('clubunio.brand.head')
</head>
@php($brand = app(\App\ClubUnio\Services\SignageBrandService::class)->design($tenant))
<body class="cu-ch-public">
<main class="cu-clubhouse cu-ch-request-form" style="--ch-accent:{{ $brand['color'] ?? '#164b8a' }};--ch-accent-ink:{{ $brand['ink'] ?? '#ffffff' }}">
    <header class="cu-ch-public-header">
        @if(!empty($brand['logo']))<img class="cu-ch-request-logo" src="{{ $brand['logo'] }}" alt="{{ $tenant->name }}">@endif
        <span>{{ $tenant->name }}</span><h1>{{ trans('clubhouse_public.title') }}</h1>
    </header>
    @if(isset($confirmation))
        <section class="cu-ch-band" role="status"><h2>{{ trans('clubhouse_public.received') }}</h2>
            <p>{{ trans('clubhouse_public.reference', ['id' => $confirmation['id']]) }}</p>
            <p>{{ trans('clubhouse_public.not_confirmed') }}</p>
        </section>
    @else
        @if($errors->any())<div class="cu-ch-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('clubunio.clubhouse.request.submit', ['tenant' => $tenant->slug, 'lang' => app()->getLocale()]) }}">
            @csrf<input type="hidden" name="form_key" value="{{ $nonce }}">
            <div class="cu-ch-honeypot" aria-hidden="true"><label>{{ trans('clubhouse_public.website') }}<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <section class="cu-ch-band cu-ch-request-grid">
                <label>{{ trans('clubhouse_public.kind') }}<select name="kind" required>
                    <option value="inquiry" @selected(old('kind') === 'inquiry')>{{ trans('clubhouse_public.inquiry') }}</option>
                    <option value="reservation" @selected(old('kind') === 'reservation')>{{ trans('clubhouse_public.reservation') }}</option>
                </select></label>
                <label>{{ trans('clubhouse_public.resource') }}<select name="resource_id"><option value="">{{ trans('clubhouse_public.no_resource') }}</option>
                    @foreach($options['resources'] as $resource)<option value="{{ $resource['id'] }}" @selected((string)old('resource_id') === (string)$resource['id'])>{{ $resource['name'] }}</option>@endforeach
                </select></label>
                <label>{{ trans('clubhouse_public.starts', ['zone' => $options['settings']['timezone']]) }}<input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"></label>
                <label>{{ trans('clubhouse_public.ends', ['zone' => $options['settings']['timezone']]) }}<input type="datetime-local" name="ends_at" value="{{ old('ends_at') }}"></label>
                <label>{{ trans('clubhouse_public.people') }}<input type="number" min="1" max="{{ $options['settings']['max_people'] }}" name="people" value="{{ old('people', 1) }}" required></label>
                <label>{{ trans('clubhouse_public.subject') }}<input name="subject" maxlength="160" value="{{ old('subject') }}" required></label>
                <label class="cu-ch-request-wide">{{ trans('clubhouse_public.message') }}<textarea name="message" maxlength="4000" rows="5" required>{{ old('message') }}</textarea></label>
                @if($options['settings']['allow_special_opening_requests'] ?? false)
                    <label class="cu-ch-request-wide cu-ch-request-consent"><input type="checkbox" name="special_opening_requested" value="1" @checked(old('special_opening_requested'))>{{ trans('clubhouse_public.special_opening') }}</label>
                @endif
            </section>
            <section class="cu-ch-band cu-ch-request-grid">
                <label>{{ trans('clubhouse_public.contact_name') }}<input name="contact_name" autocomplete="name" maxlength="160" value="{{ old('contact_name') }}" required></label>
                <label>{{ trans('clubhouse_public.contact_email') }}<input type="email" name="contact_email" autocomplete="email" maxlength="255" value="{{ old('contact_email') }}" required></label>
                <label>{{ trans('clubhouse_public.contact_phone') }}<input type="tel" name="contact_phone" autocomplete="tel" maxlength="40" value="{{ old('contact_phone') }}"></label>
                <label class="cu-ch-request-wide cu-ch-request-consent"><input type="checkbox" name="privacy_confirmed" value="1" required @checked(old('privacy_confirmed'))>{{ trans('clubhouse_public.privacy') }}</label>
            </section>
            <button type="submit" class="cu-ch-request-submit">@svg('heroicon-o-paper-airplane') {{ trans('clubhouse_public.submit') }}</button>
        </form>
    @endif
    <a class="cu-ch-link" href="{{ route('clubunio.clubhouse.public', ['tenant' => $tenant->slug, 'lang' => app()->getLocale()]) }}">@svg('heroicon-o-arrow-left') {{ trans('clubhouse_public.back') }}</a>
    <footer class="clubunio-panel-attribution">Powered by ClubUnio</footer>
</main>
</body></html>
