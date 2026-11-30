<section aria-label="{{ trans('owner_support.title') }}">
    <h2>{{ trans('owner_support.title') }}</h2>
    <p>{{ trans('owner_support.description') }}</p>
    @if(session(\App\ClubUnio\Services\OwnerSupport::KEY))
        <form method="post" action="{{ route('clubunio.platform.owner-support.stop') }}">@csrf
            <button type="submit">{{ trans('owner_support.stop') }}</button>
        </form>
    @else
        <form method="post" action="{{ route('clubunio.platform.owner-support.start', ['id' => $tenant->id]) }}">@csrf
            <label for="owner-support-reason">{{ trans('owner_support.reason') }}</label>
            <input id="owner-support-reason" name="reason" value="{{ old('reason') }}" required minlength="10" maxlength="500" aria-describedby="owner-support-reason-hint">
            <p id="owner-support-reason-hint">{{ trans('owner_support.reason_hint') }}</p>
            <label for="owner-support-target">{{ trans('owner_support.mode') }}</label>
            <select id="owner-support-target" name="target_id">
                <option value="">{{ trans('owner_support.full_access') }}</option>
                @foreach(($accounts ?? collect())->where('active', true) as $supportTarget)
                    <option value="{{ $supportTarget->id }}">{{ trans('owner_support.target_option', ['target' => $supportTarget->display_name]) }}</option>
                @endforeach
            </select>
            <p>{{ trans('owner_support.view_hint') }}</p>
            @error('reason')<p role="alert">{{ $message }}</p>@enderror
            <button type="submit">{{ trans('owner_support.start') }}</button>
        </form>
    @endif
</section>
