<li wire:key="queue-{{ $kind }}-{{ $row['id'] }}">
    <div class="cu-approval-entry">
        <div class="cu-workflow-heading">
            <div><h3>{{ $row['title'] }}</h3><p class="cu-module-note">{{ $row['label'] }}</p></div>
            <x-filament::button color="gray" size="sm" icon="heroicon-o-eye" wire:click="select({{ $row['id'] }})" wire:loading.attr="disabled" :aria-label="trans('workspace.review_entry',['label'=>$row['label']])">{{ trans('workspace.select') }}</x-filament::button>
        </div>
        <dl class="cu-workflow-facts cu-approval-entry-facts">
            @foreach($row['facts'] as $fact)<div><dt>{{ $fact['label'] }}</dt><dd>{{ $fact['value'] }}</dd></div>@endforeach
        </dl>
    </div>
</li>
