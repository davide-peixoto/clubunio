<section id="website-addons" class="{{ $platform ? 'sp-reading' : 'cs-knowledge' }}" aria-labelledby="addon-heading">
    <h2 id="addon-heading">{{ trans('website_addons.title') }}</h2>
    <p>{{ trans('website_addons.lead') }}</p>
    <p>{{ trans('website_addons.prepare') }}</p>
    <p><code style="overflow-wrap:anywhere">https://app.clubunio.com/api/v1/website-embeds/&lt;ID&gt;/{{ app()->getLocale() }}</code></p>
    @foreach($websiteAddons as $cms=>$addon)
        <details id="addon-{{ $cms }}" @if(count($websiteAddons) === 1) open @endif>
            <summary>{{ $addon['title'] }}</summary>
            <ol>
                @foreach($addon['steps'] as $step)<li>{{ $step }}</li>@endforeach
            </ol>
            @if($cms === 'wordpress')
                <p><code style="overflow-wrap:anywhere">[clubunio_embed url="https://app.clubunio.com/api/v1/website-embeds/&lt;ID&gt;/{{ app()->getLocale() }}" height="480"]</code></p>
            @endif
            <a class="{{ $platform ? 'sp-button' : 'cs-text-link' }}" href="?tab=knowledge&amp;addon={{ $cms }}" download="{{ $addon['file'] }}">
                {{ trans('website_addons.download', ['file'=>$addon['file']]) }}
            </a>
            <p>SHA-256 <code style="overflow-wrap:anywhere">{{ $addon['hash'] }}</code></p>
        </details>
    @endforeach
    <p>{{ trans('website_addons.check') }}</p>
    <p>{{ trans('website_addons.remove') }}</p>
</section>
