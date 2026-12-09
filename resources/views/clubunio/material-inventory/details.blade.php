<div class="space-y-6">
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach(['name', 'title', 'name_de', 'name_en', 'code', 'article_name', 'location_name', 'quantity', 'size', 'number', 'color', 'manufacturer', 'edition'] as $field)
            @if(filled($record[$field] ?? null))
                <div><dt class="text-sm text-gray-500 dark:text-gray-400">{{ trans('material_inventory_ui.'.match($field) {'article_name'=>'article', 'location_name'=>'location', 'title'=>'name', default=>$field}) }}</dt><dd class="font-medium break-words">{{ $record[$field] }}</dd></div>
            @endif
        @endforeach
    </dl>
    @if($evidenceLinks)
        <x-filament::section :heading="trans('material_inventory_ui.receipts')">
            <ul class="space-y-3">
                @foreach($evidenceLinks as $link)
                    <li><x-filament::link :href="$link['url']" icon="heroicon-o-document-text" target="_blank" rel="noopener">{{ $link['title'] }}</x-filament::link></li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
    @if($prints)
        <x-filament::section :heading="trans('material_inventory_ui.prints')">
            <dl class="space-y-4">
                @foreach($prints as $position => $fields)
                    <div><dt class="font-medium">{{ trans('material_inventory_ui.'.$position) }}</dt><dd class="text-sm">
                        @foreach($fields as $field => $value)
                            @if(filled($value))<div><span class="text-gray-500 dark:text-gray-400">{{ trans('material_inventory_ui.'.($field === 'color' ? 'print_colour' : $field)) }}:</span> {{ $value }}</div>@endif
                        @endforeach
                    </dd></div>
                @endforeach
            </dl>
        </x-filament::section>
    @endif
    @if($items)
        <x-filament::section :heading="trans('material_inventory_ui.items')">
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach($items as $item)
                    <li class="py-3 flex flex-wrap items-center gap-3"><span class="font-medium">{{ $item['name'] }}</span>
                        @if(filled($item['size']))<x-filament::badge color="gray">{{ trans('material_inventory_ui.size') }}: {{ $item['size'] }}</x-filament::badge>@endif
                        @if(filled($item['number']))<x-filament::badge color="gray">{{ trans('material_inventory_ui.number') }}: {{ $item['number'] }}</x-filament::badge>@endif
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
    @if(isset($record['snapshot']) && is_array($record['snapshot']))
        <x-filament::section :heading="trans('material_inventory_ui.snapshot')">
            @include('clubunio.material-inventory.snapshot', ['snapshot' => $record['snapshot']])
        </x-filament::section>
    @endif
    @if(isset($record['details']) && is_array($record['details']))
        <x-filament::section :heading="trans('material_inventory_ui.reference')">
            @include('clubunio.material-inventory.snapshot', ['snapshot' => $record['details']])
        </x-filament::section>
    @endif
</div>
