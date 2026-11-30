<aside role="region" aria-label="{{ trans('owner_support.title') }}" style="position:sticky;top:0;z-index:10000;padding:12px 20px;background:#123e73;color:white;display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <strong>{{ trans('owner_support.banner', ['tenant' => $tenant->name, 'actor' => $actor->display_name]) }}</strong>
    @if($target ?? null)<span>{{ trans('owner_support.viewing', ['target' => $target->display_name]) }}</span>@endif
    <a href="{{ route('clubunio.platform.index') }}" style="color:inherit;text-decoration:underline">{{ trans('owner_support.platform') }}</a>
    <form method="post" action="{{ route('clubunio.platform.owner-support.stop') }}" style="margin:0">@csrf
        <button type="submit" style="border:1px solid white;border-radius:6px;padding:6px 12px;color:inherit;background:transparent">{{ trans('owner_support.stop') }}</button>
    </form>
</aside>
