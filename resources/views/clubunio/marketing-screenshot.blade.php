@php
    $phone = str_starts_with($screen, 'app_');
    $imageRoot = $phone ? '/images/marketing/2026-11-24/'.$locale.'/' : $screenRoot;
    $filename = str_replace('_', '-', $screen).($phone ? '.png' : '.jpg');
@endphp
<figure class="product-shot {{ $phone ? 'phone-shot' : '' }}">
    <a href="{{ $imageRoot.$filename }}" data-lightbox aria-label="{{ $t('enlarge') }} – {{ $t('screen_'.$screen) }}">
        <img loading="lazy" src="{{ $imageRoot.$filename }}" alt="{{ $t('screenshot', ['feature' => $t('screen_'.$screen)]) }}" width="{{ $phone ? 1080 : ($screen === 'signage' ? 2304 : 2289) }}" height="{{ $phone ? 2400 : ($screen === 'signage' ? 1070 : 1063) }}">
    </a>
    <figcaption>{{ $t('screen_'.$screen) }}</figcaption>
</figure>
