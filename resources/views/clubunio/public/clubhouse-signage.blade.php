<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ trans('clubhouse_signage.title') }} · {{ $tenant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse-signage.css') }}?v=3">
    @include('clubunio.brand.head')
    <script src="{{ asset('js/clubunio-clubhouse-signage.js') }}?v=1" defer></script>
</head>
<body class="chs-kiosk">
    @include('clubunio.clubhouse.signage-board', ['kiosk'=>true])
</body>
</html>

