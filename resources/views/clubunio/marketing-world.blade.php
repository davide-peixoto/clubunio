<section class="world-panel" id="world-{{ $world }}" aria-labelledby="world-tab-{{ $world }}">
    <div class="world-copy">
        <span class="world-number" aria-hidden="true">0{{ $loop->iteration }}</span>
        <h3>{{ $t('refresh_'.$world.'_title') }}</h3>
        <p>{{ $t('refresh_'.$world.'_text') }}</p>
        <p class="world-capabilities">{{ $t('refresh_'.$world.'_items') }}</p>
        @if($world === 'organisation')
            <details class="finance-details" id="club-finance">
                <summary>{{ $t('finance_summary') }}</summary>
                <ul>@foreach(['invoices', 'contacts', 'expenses', 'handover', 'status', 'reports'] as $capability)<li><strong>{{ $t('finance_'.$capability.'_title') }}</strong><span>{{ $t('finance_'.$capability.'_text') }}</span></li>@endforeach</ul>
                <p class="small-note">{{ $t('finance_scope') }}</p>
            </details>
        @endif
        <a class="button" href="#inquiry">{{ $t('refresh_discuss') }} ↗</a>
    </div>
    <div class="world-preview">
        <div class="preview-card"><span class="preview-dot" aria-hidden="true"></span><strong>{{ $t('refresh_'.$world.'_visual') }}</strong><p>{{ $t('refresh_'.$world.'_benefit') }}</p></div>
        <div class="preview-pills">@foreach(explode('|', $t('refresh_'.$world.'_pills')) as $pill)<span>{{ $pill }}</span>@endforeach</div>
        <div class="preview-links">
            @foreach($screens as $screen)
                @php $path = str_starts_with($screen, 'app_') ? '/images/marketing/2026-11-24/'.$locale.'/'.str_replace('_', '-', $screen).'.png' : $screenRoot.$screen.'.jpg'; @endphp
                <a href="{{ $path }}" data-lightbox data-preview-label="{{ $t('screen_'.$screen) }}">{{ $t('screen_'.$screen) }} <span aria-hidden="true">↗</span></a>
            @endforeach
        </div>
        <small>{{ $t('refresh_demo_data') }}</small>
    </div>
</section>
