<div class="space-y-4">
    @if (! $details['found'])
        <p>{{ trans('association.not_found') }}</p>
    @else
        <dl class="space-y-2">
            @foreach (['clubOwnerName' => 'club', 'qualificationTypeText' => 'qualification', 'licenceTypeText' => 'licence', 'playerStateText' => 'state'] as $field => $label)
                <div><dt class="font-medium">{{ trans('association.'.$label) }}</dt><dd>{{ $details[$field] ?: '–' }}</dd></div>
            @endforeach
        </dl>
        <img src="{{ route('clubunio.members.sfv-photo', ['member' => $memberId]) }}" alt="{{ trans('association.photo') }}" class="max-h-64 rounded" loading="lazy">
    @endif
</div>
