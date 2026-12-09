@if(session(\App\ClubUnio\Services\OwnerSupport::KEY))
    <form method="post" action="{{ route('clubunio.platform.owner-support.stop') }}" class="owner-inline-form">@csrf
        <button type="submit" class="secondary">@svg('heroicon-o-arrow-uturn-left') {{ trans('owner_support.stop') }}</button>
    </form>
@else
    @php
        $supportDialogId = 'cu-support-dialog-'.(int) $tenant->id;
        $supportFieldPrefix = 'cu-support-'.(int) $tenant->id;
        $supportFormSubmitted = (string) old('support_tenant_id', '') === (string) $tenant->id;
        $supportDialogReopen = $supportFormSubmitted && ($errors->has('reason') || $errors->has('target_id') || old('reason') !== null);
    @endphp
    <button type="button" class="secondary" data-platform-dialog-open="{{ $supportDialogId }}" aria-haspopup="dialog" aria-controls="{{ $supportDialogId }}">
        @svg('heroicon-o-lifebuoy') {{ trans('owner_support.start') }}
    </button>
    <dialog id="{{ $supportDialogId }}" class="platform-dialog" aria-labelledby="{{ $supportFieldPrefix }}-title" aria-describedby="{{ $supportFieldPrefix }}-intro" @if($supportDialogReopen) data-platform-dialog-auto-open @endif>
        <div class="platform-dialog__header">
            <div><p class="owner-eyebrow">{{ $tenant->name }}</p><h2 id="{{ $supportFieldPrefix }}-title">{{ trans('owner_support.title') }}</h2></div>
            <button type="button" class="icon-button" data-platform-dialog-close="{{ $supportDialogId }}" aria-label="{{ trans('owner_support.close') }}">@svg('heroicon-o-x-mark')</button>
        </div>
        <form method="post" action="{{ route('clubunio.platform.owner-support.start', ['id' => $tenant->id]) }}" class="platform-form">
            @csrf
            <input type="hidden" name="support_tenant_id" value="{{ $tenant->id }}">
            <div class="platform-dialog__body">
                <p id="{{ $supportFieldPrefix }}-intro">{{ trans('owner_support.dialog_intro') }}</p>
                <label for="{{ $supportFieldPrefix }}-reason">{{ trans('owner_support.reason') }}</label>
                <textarea id="{{ $supportFieldPrefix }}-reason" name="reason" rows="3" required minlength="10" maxlength="500" autofocus aria-describedby="{{ $supportFieldPrefix }}-reason-hint" @if($supportFormSubmitted && $errors->has('reason')) aria-invalid="true" @endif>{{ $supportFormSubmitted ? old('reason') : '' }}</textarea>
                <p id="{{ $supportFieldPrefix }}-reason-hint" class="owner-field-hint">{{ trans('owner_support.reason_hint') }}</p>
                @if($supportFormSubmitted) @error('reason')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                <label for="{{ $supportFieldPrefix }}-target">{{ trans('owner_support.mode') }}</label>
                <select id="{{ $supportFieldPrefix }}-target" name="target_id" aria-describedby="{{ $supportFieldPrefix }}-mode-hint" @if($supportFormSubmitted && $errors->has('target_id')) aria-invalid="true" @endif>
                    <option value="">{{ trans('owner_support.full_access') }}</option>
                    @foreach(($accounts ?? collect())->where('active', true) as $supportTarget)
                        <option value="{{ $supportTarget->id }}" @selected($supportFormSubmitted && (string) old('target_id') === (string) $supportTarget->id)>{{ trans('owner_support.target_option', ['target' => $supportTarget->display_name]) }}</option>
                    @endforeach
                </select>
                <p id="{{ $supportFieldPrefix }}-mode-hint" class="owner-field-hint">{{ trans('owner_support.mode_hint') }}</p>
                @if($supportFormSubmitted) @error('target_id')<p role="alert" class="owner-field-error">{{ $message }}</p>@enderror @endif
                <details class="owner-disclosure"><summary>{{ trans('owner_support.help') }}</summary><p>{{ trans('owner_support.description') }}</p><p>{{ trans('owner_support.view_hint') }}</p></details>
            </div>
            <div class="platform-dialog__footer">
                <button type="button" class="secondary" data-platform-dialog-close="{{ $supportDialogId }}">{{ trans('owner_support.cancel') }}</button>
                <button type="submit" class="primary">@svg('heroicon-o-arrow-right') {{ trans('owner_support.start') }}</button>
            </div>
        </form>
    </dialog>
@endif
