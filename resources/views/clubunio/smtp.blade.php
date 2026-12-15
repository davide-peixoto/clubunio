@extends('clubunio.workspace.layout', ['module' => 'bexio'])

@section('content')
<header class="page-heading">
    <h1>{{ trans('platform_smtp.title') }}</h1>
</header>
@if(!$ready)
    <p role="status">{{ trans('platform_smtp.migration_required') }}</p>
@else
    <p>{{ trans($smtp['enabled'] ? 'platform_smtp.active' : 'platform_smtp.default_transport') }}</p>
    @if($smtp['expires_at'])
        <p>{{ trans('platform_smtp.secret_expiry', ['date' => substr($smtp['expires_at'], 0, 10)]) }}</p>
    @endif
    @if(!$smtp['enabled'] || $smtp['provider'] === 'microsoft365')
        <h2>{{ trans('platform_smtp.setup_graph_title') }}</h2>
        <p>{{ trans('platform_smtp.setup_graph_help') }}</p>
        <form method="post" action="{{ route('clubunio.smtp.graph-download') }}" class="planning-form">
            @csrf
            @include('clubunio.workspace.context')
            <label>{{ trans('platform_smtp.from_address') }}
                <input type="email" name="sender" maxlength="254" value="{{ old('sender', $smtp['from_address']) }}" @readonly($smtp['provider'] === 'microsoft365') required>
            </label>
            <label>{{ trans('platform_smtp.secret_months') }}
                <input type="number" name="secret_months" min="1" max="24" value="{{ old('secret_months', 24) }}" required>
            </label>
            <div class="actions">
                <x-filament::button type="submit">{{ trans($smtp['provider'] === 'microsoft365' ? 'platform_smtp.setup_graph_rotate' : 'platform_smtp.setup_graph_download') }}</x-filament::button>
            </div>
        </form>
    @endif
    <form method="post" action="{{ route('clubunio.smtp.save') }}" class="planning-form">
        @csrf
        @include('clubunio.workspace.context')
        @include('clubunio.mail-transport-fields', ['providerUrl' => fn (string $provider) => route('clubunio.smtp.show', ['provider' => $provider])])
        <div class="actions"><x-filament::button type="submit">{{ trans('platform_smtp.save') }}</x-filament::button></div>
    </form>
    <details>
        <summary>{{ trans('platform_smtp.delivery_scope') }}</summary>
        <p>{{ trans('platform_smtp.hint') }}</p>
    </details>
@endif
@endsection
