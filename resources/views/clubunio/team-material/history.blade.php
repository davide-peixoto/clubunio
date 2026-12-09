<div class="space-y-4">
    <dl class="grid grid-cols-2 gap-2">@foreach(['effective_quantity', 'available', 'outstanding', 'lost', 'replaced'] as $key)<dt>{{ trans('team_material.'.$key) }}</dt><dd>{{ $material[$key] }}</dd>@endforeach</dl>
    <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr>@foreach(['receipt_id','member_id','quantity','returned','lost','outstanding','state'] as $key)<th class="p-2 text-start">{{ trans('team_material.'.$key) }}</th>@endforeach</tr></thead><tbody>
    @foreach($material['handovers'] as $row)<tr>@foreach(['receipt_id','member_id','quantity','returned','lost','outstanding','state'] as $key)<td class="p-2">{{ $key === 'state' ? trans('team_material.'.($row[$key] ?? 'draft')) : $row[$key] }}</td>@endforeach</tr>@endforeach
    </tbody></table></div>
    <ul class="divide-y">@foreach($material['events'] as $event)<li class="py-3"><strong>{{ trans('team_material.'.$event['operation']) }}</strong> &middot; {{ $event['created_at'] }} &middot; {{ trans('team_material.actor_id') }} #{{ $event['actor_id'] }}<p>{{ $event['data']['reason'] ?? '' }}</p></li>@endforeach</ul>
</div>
