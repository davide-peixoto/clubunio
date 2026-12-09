@foreach(($structuredContent['sections'] ?? []) as $section)
    <section class="cu-ch-band" style="overflow-wrap:anywhere">
        <h4 style="display:flex;align-items:center;gap:8px"><span aria-hidden="true" style="width:20px;height:20px;flex:none">@svg('heroicon-o-cake')</span>{{ $section['title'] }}</h4>
        <dl>
        @foreach($section['items'] as $item)
            <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,7.5rem);gap:8px;padding:8px 0">
                <dt><strong>{{ $item['name'] }}</strong>
                    @if($item['description'])<p>{{ $item['description'] }}</p>@endif
                    @if($item['allergens'])<p><small><span aria-hidden="true" style="display:inline-block;width:16px;height:16px;vertical-align:middle">@svg('heroicon-o-exclamation-triangle')</span> {{ trans('clubhouse_import.allergens') }}: {{ implode(', ', $item['allergens']) }}</small></p>@endif
                    @if($item['dietary'])<p><small>{{ implode(', ', $item['dietary']) }}</small></p>@endif
                </dt>
                <dd style="text-align:right;min-width:0;max-width:7.5rem;overflow-wrap:anywhere">@if($item['price_chf'] !== null)CHF {{ $item['price_chf'] }}@else{{ trans('clubhouse_import.no_price') }}@endif</dd>
            </div>
        @endforeach
        </dl>
    </section>
@endforeach
