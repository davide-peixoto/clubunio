@php
    $providers = ['smtp', 'microsoft365'];
    $chosen = old('provider', request()->query('provider', $smtp['legacy_microsoft'] ? 'microsoft365' : $smtp['provider']));
    $chosen = in_array($chosen, $providers, true) ? $chosen : $smtp['provider'];
    $sameProvider = $chosen === $smtp['provider'];
@endphp
<fieldset>
    <legend>{{ trans('platform_smtp.provider') }}</legend>
    @foreach($providers as $option)
        <a href="{{ $providerUrl($option) }}" @if($chosen === $option) aria-current="true" @endif>
            {{ trans('platform_smtp.provider_'.$option) }}
        </a>
    @endforeach
</fieldset>
@if($smtp['legacy_microsoft'])
    <p role="status">{{ trans('platform_smtp.microsoft_required') }}</p>
@endif
<input type="hidden" name="provider" value="{{ $chosen }}">
<input type="hidden" name="revision" value="{{ $smtp['revision'] }}">
<input type="hidden" name="enabled" value="0">
<label>
    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $smtp['enabled']))>
    {{ trans('platform_smtp.enabled') }}
</label>
<label>{{ trans('platform_smtp.from_address') }}
    <input type="email" name="from_address" maxlength="254" required value="{{ old('from_address', $smtp['from_address']) }}">
</label>
<fieldset>
    <legend>{{ trans('platform_smtp.connection') }}</legend>
    @if($chosen === 'smtp')
        <label>{{ trans('platform_smtp.host') }}
            <input name="host" maxlength="253" required value="{{ old('host', $sameProvider ? $smtp['host'] : '') }}" autocomplete="off">
        </label>
        <label>{{ trans('platform_smtp.port') }}
            <select name="port">
                @foreach([465,587] as $port)
                    <option value="{{ $port }}" @selected((int)old('port', $smtp['port']) === $port)>{{ trans($port === 465 ? 'platform_smtp.tls_implicit' : 'platform_smtp.tls_start') }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ trans('platform_smtp.username') }}
            <input name="username" maxlength="254" required value="{{ old('username', $sameProvider ? $smtp['username'] : '') }}" autocomplete="off">
        </label>
    @else
        <p>{{ trans('platform_smtp.graph_scope') }}</p>
        @foreach(['directory_id', 'client_id'] as $field)
            <label>{{ trans('platform_smtp.'.$field) }}
                <input name="{{ $field }}" maxlength="36" required value="{{ old($field, $smtp[$field]) }}" autocomplete="off">
            </label>
        @endforeach
    @endif
    <label>{{ trans($chosen === 'smtp' ? 'platform_smtp.password' : 'platform_smtp.client_secret') }}
        <input type="password" name="password" maxlength="1024" autocomplete="new-password" @required(!$sameProvider || !$smtp['has_password'])>
    </label>
    @if($sameProvider && $smtp['has_password'])
        <p>{{ trans('platform_smtp.password_kept') }}</p>
    @endif
</fieldset>
<label>{{ trans('platform_smtp.reason') }}
    <input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}">
</label>
