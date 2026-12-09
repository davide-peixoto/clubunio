@extends('clubunio.platform.layout')
@section('title', __('platform_users.title').' · ClubUnio')
@section('content')
<header class="owner-page-heading">
    <div><p class="owner-eyebrow">{{ trans('platform_accounts_ui.section') }}</p><h1>{{ __('platform_users.title') }}</h1><p>{{ trans('platform_accounts_ui.description') }}</p></div>
    <div class="owner-page-actions"><span class="owner-status-pill is-muted">{{ trans('platform_accounts_ui.total', ['count' => $rows->total()]) }}</span><button type="button" class="primary" data-platform-dialog-open="cu-platform-account-create" aria-haspopup="dialog" aria-controls="cu-platform-account-create">@svg('heroicon-o-user-plus') {{ __('platform_users.create') }}</button></div>
</header>
<div class="owner-account-grid">
    @forelse($rows as $row)
        @php
            $invitation = $invites->get($row->id);
            $mapped = in_array((int) $row->id, $mappedIds, true) || $invitation?->activated_at;
            $ownAccount = (int) $row->id === (int) $actor->id;
            $accountPrefix = 'cu-platform-account-'.(int) $row->id;
            $accountFormSubmitted = (string) old('account_id', '') === (string) $row->id;
            $accountOperation = $accountFormSubmitted ? old('operation') : null;
        @endphp
        <article id="{{ $accountPrefix }}" class="owner-account-card" aria-labelledby="{{ $accountPrefix }}-name">
            <header class="owner-account-card__header"><div class="owner-account-identity"><span class="owner-account-avatar" aria-hidden="true">@svg('heroicon-o-user-circle')</span><div><h2 id="{{ $accountPrefix }}-name">{{ $row->display_name }}</h2><p class="owner-account-username">{{ $row->username }}</p></div></div>@if($ownAccount)<span class="owner-status-pill is-muted">{{ trans('platform_accounts_ui.your_account') }}</span>@endif</header>
            <dl class="owner-account-card__meta">
                <div><dt>{{ trans('platform_accounts_ui.account_state') }}</dt><dd><span class="owner-status-pill {{ $row->active ? 'is-active' : 'is-muted' }}">{{ __($row->active ? 'Aktiv' : 'Inaktiv') }}</span></dd></div>
                <div><dt>{{ trans('platform_accounts_ui.platform_state') }}</dt><dd><span class="owner-status-pill {{ $row->platform_active ? 'is-active' : 'is-muted' }}">{{ __($row->platform_active ? 'Aktiv' : 'Inaktiv') }}</span></dd></div>
                <div><dt>{{ trans('platform_accounts_ui.identity_provider') }}</dt><dd>{{ __($mapped ? 'platform_users.linked' : ($invitation?->invited_at ? 'keycloak.status.invited' : 'platform_users.unlinked')) }}</dd></div>
            </dl>
            <div class="owner-account-actions">
                @if($row->platform_active)
                    <details class="owner-disclosure" @if($errors->any() && $accountOperation==='rename') open @endif><summary>@svg('heroicon-o-pencil-square') {{ __('platform_users.edit') }}</summary>
                        <form method="post" action="{{ route('clubunio.platform.users.change', $row->id) }}" class="platform-form">@csrf<input type="hidden" name="operation" value="rename"><input type="hidden" name="account_id" value="{{ $row->id }}">
                            <label for="{{ $accountPrefix }}-display-name">{{ __('Anzeigename') }}</label><input id="{{ $accountPrefix }}-display-name" name="display_name" required maxlength="255" value="{{ $accountOperation==='rename' ? old('display_name', $row->display_name) : $row->display_name }}" @if($accountOperation==='rename' && $errors->has('display_name')) aria-invalid="true" @endif>
                            @if($accountOperation==='rename') @error('display_name')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                            <label for="{{ $accountPrefix }}-rename-reason">{{ __('Begründung') }}</label><input id="{{ $accountPrefix }}-rename-reason" name="reason" required minlength="10" maxlength="500" value="{{ $accountOperation==='rename' ? old('reason') : '' }}" @if($accountOperation==='rename' && $errors->has('reason')) aria-invalid="true" @endif>
                            @if($accountOperation==='rename') @error('reason')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                            <div class="platform-actions"><button type="submit" class="primary">{{ __('Speichern') }}</button></div>
                        </form>
                    </details>
                @endif
                @if($invitesEnabled && !$mapped && $row->active && $row->platform_active && !$ownAccount && filter_var($row->username, FILTER_VALIDATE_EMAIL))
                    <details class="owner-disclosure" @if($errors->any() && $accountOperation==='invite') open @endif><summary>@svg('heroicon-o-envelope') {{ __($invitation?->invited_at ? 'keycloak.resend' : 'keycloak.migration') }}</summary>
                        <form method="post" action="{{ route('clubunio.platform.users.invite', $row->id) }}" class="platform-form">@csrf<input type="hidden" name="email" value="{{ mb_strtolower(trim($row->username)) }}"><input type="hidden" name="account_id" value="{{ $row->id }}"><input type="hidden" name="operation" value="invite">
                            <label class="owner-checkbox" for="{{ $accountPrefix }}-confirm-recipient"><input id="{{ $accountPrefix }}-confirm-recipient" type="checkbox" name="confirmed" value="1" required @checked($accountOperation==='invite' && old('confirmed')) @if($accountOperation==='invite' && $errors->has('confirmed')) aria-invalid="true" @endif> {{ __('platform_users.confirm_recipient') }}: {{ $row->username }}</label>
                            @if($accountOperation==='invite') @error('confirmed')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @error('email')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                            <div class="platform-actions"><button type="submit" class="primary">{{ __('keycloak.send_invitations') }}</button></div>
                        </form>
                    </details>
                @endif
                @if(!$ownAccount)
                    <details class="owner-disclosure owner-disclosure--danger" @if($errors->any() && in_array($accountOperation,['revoke','remove'],true)) open @endif><summary>@svg('heroicon-o-shield-exclamation') {{ trans('platform_accounts_ui.manage_access') }}</summary>
                        @if($row->platform_active)
                            <form method="post" action="{{ route('clubunio.platform.users.change', $row->id) }}" class="platform-form">@csrf<input type="hidden" name="operation" value="revoke"><input type="hidden" name="account_id" value="{{ $row->id }}">
                                <p>{{ trans('platform_accounts_ui.revoke_hint') }}</p><label for="{{ $accountPrefix }}-revoke-reason">{{ __('Begründung') }}</label><input id="{{ $accountPrefix }}-revoke-reason" name="reason" required minlength="10" maxlength="500" value="{{ $accountOperation==='revoke' ? old('reason') : '' }}" @if($accountOperation==='revoke' && $errors->has('reason')) aria-invalid="true" @endif>
                                @if($accountOperation==='revoke') @error('reason')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                                <div class="platform-actions"><button type="submit" class="secondary">@svg('heroicon-o-lock-closed') {{ __('platform_users.revoke') }}</button></div>
                            </form>
                        @endif
                        <form method="post" action="{{ route('clubunio.platform.users.change', $row->id) }}" class="platform-form">@csrf<input type="hidden" name="operation" value="remove"><input type="hidden" name="account_id" value="{{ $row->id }}">
                            <p>{{ trans('platform_accounts_ui.remove_hint') }}</p><label for="{{ $accountPrefix }}-remove-reason">{{ __('Begründung') }}</label><input id="{{ $accountPrefix }}-remove-reason" name="reason" required minlength="10" maxlength="500" value="{{ $accountOperation==='remove' ? old('reason') : '' }}" @if($accountOperation==='remove' && $errors->has('reason')) aria-invalid="true" @endif>
                            @if($accountOperation==='remove') @error('reason')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                            <div class="platform-actions"><button type="submit" class="secondary">@svg('heroicon-o-trash') {{ __('platform_users.remove') }}</button></div>
                        </form>
                    </details>
                @endif
            </div>
        </article>
    @empty
        <div class="owner-empty-state"><span aria-hidden="true">@svg('heroicon-o-user-group')</span><h2>{{ trans('platform_accounts_ui.empty_title') }}</h2><p>{{ trans('platform_accounts_ui.empty_description') }}</p></div>
    @endforelse
</div>
<div class="owner-pagination">{{ $rows->links() }}</div>
<dialog id="cu-platform-account-create" class="platform-dialog" aria-labelledby="cu-platform-account-create-title" aria-describedby="cu-platform-account-create-intro" @if(session()->hasOldInput('username') && $errors->any()) data-platform-dialog-auto-open @endif>
    <div class="platform-dialog__header"><div><p class="owner-eyebrow">{{ trans('platform_accounts_ui.section') }}</p><h2 id="cu-platform-account-create-title">{{ __('platform_users.create') }}</h2></div><button type="button" class="icon-button" data-platform-dialog-close="cu-platform-account-create" aria-label="{{ trans('platform_accounts_ui.close') }}">@svg('heroicon-o-x-mark')</button></div>
    <form method="post" action="{{ route('clubunio.platform.users.create') }}" class="platform-form">@csrf
        <div class="platform-dialog__body">
            <p id="cu-platform-account-create-intro">{{ trans('platform_accounts_ui.create_hint') }}</p>
            <label for="cu-platform-create-username">{{ __('Benutzername') }}</label><input id="cu-platform-create-username" name="username" required maxlength="255" autocomplete="off" value="{{ old('username') }}" autofocus>
            @error('username')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror
            <label for="cu-platform-create-name">{{ __('Anzeigename') }}</label><input id="cu-platform-create-name" name="display_name" required maxlength="255" value="{{ session()->hasOldInput('username') ? old('display_name') : '' }}">
            @error('display_name')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror
            <label for="cu-platform-create-password">{{ __('Passwort') }}</label><input id="cu-platform-create-password" type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password">
            <label for="cu-platform-create-confirmation">{{ __('Passwort bestätigen') }}</label><input id="cu-platform-create-confirmation" type="password" name="password_confirmation" required minlength="12" maxlength="72" autocomplete="new-password">
            @error('password')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror
            <label for="cu-platform-create-reason">{{ __('Begründung') }}</label><input id="cu-platform-create-reason" name="reason" required minlength="10" maxlength="500" value="{{ session()->hasOldInput('username') ? old('reason') : '' }}">
            @error('reason')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="platform-dialog__footer"><button type="button" class="secondary" data-platform-dialog-close="cu-platform-account-create">{{ trans('platform_accounts_ui.cancel') }}</button><button type="submit" class="primary">@svg('heroicon-o-user-plus') {{ __('platform_users.create') }}</button></div>
    </form>
</dialog>
@endsection
