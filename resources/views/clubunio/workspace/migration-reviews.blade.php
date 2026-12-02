<x-filament-panels::page>
<div class="cu-workflow">
    <p class="cu-module-note">{{ trans('migration_review.help') }}</p>
    @if($kind==='members')<p>{{ trans('migration_review.rules_help') }}</p>@endif
    <div class="cu-workflow-section" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end">
        <label class="cu-workflow-field">{{ trans('migration_review.kind') }}<select wire:model.live="kind">@foreach($kinds as $item)<option value="{{ $item }}">{{ trans('migration_review.'.$item) }}</option>@endforeach</select></label>
        <label class="cu-workflow-field">{{ trans('migration_review.state') }}<select wire:model.live="state">@foreach($kind==='members'?['open','resolved','ignored']:['open','resolved'] as $item)<option value="{{ $item }}">{{ trans('migration_review.'.$item) }} ({{ $report['counts'][$item] }})</option>@endforeach</select></label>
        <label class="cu-workflow-field">{{ trans('migration_review.reason') }}<select wire:model.live="reason"><option value="">{{ trans('migration_review.all_reasons') }}</option>@foreach($report['reasons'] as $code)<option value="{{ $code }}">{{ app(\App\ClubUnio\Services\MigrationReviewList::class)->reason($kind,$code) }}</option>@endforeach</select></label>
        <label class="cu-workflow-field">{{ trans('migration_review.search') }}<x-filament::input.wrapper><x-filament::input wire:model.live.debounce.400ms="search" maxlength="100" /></x-filament::input.wrapper></label>
        <x-filament::button color="gray" wire:click="$refresh">{{ trans('migration_review.refresh') }}</x-filament::button>
    </div>
    <p role="status">{{ trans('migration_review.count',['count'=>$report['total']]) }}</p>
    <div class="cu-workflow-cards">
    @forelse($report['rows'] as $row)
        <article class="cu-workflow-section">
            <h2>{{ $kind==='members'?$row->display_name:($row->first_name.' '.$row->last_name) }} <small>#{{ $row->id }}</small></h2>
            @foreach($kind==='members'?[$row->review_reason]:$row->review_reasons as $code)<p>{{ app(\App\ClubUnio\Services\MigrationReviewList::class)->reason($kind,$code) }}</p>@endforeach
            @if($kind==='members')
                <details><summary>{{ trans('migration_review.original_contacts') }}</summary>
                    @foreach(['mother','father'] as $side)<p><strong>{{ trans('migration_review.'.$side) }}:</strong> {{ $row->{$side.'_name'}?:'–' }} · {{ $row->{$side.'_email'}?:'–' }} · {{ $row->{$side.'_mobile'}?:'–' }}</p>@endforeach
                    <p>{{ trans('migration_review.member_help') }}</p>
                </details>
                <a href="{{ \App\ClubUnio\Resources\MemberResource::getUrl('view',['record'=>$row->id]) }}" target="_blank" rel="noopener">{{ trans('migration_review.open_member') }} ↗</a>
            @else
                <details><summary>{{ trans('migration_review.original_contacts') }}</summary>
                    @foreach(['mother','father'] as $side)<p><strong>{{ trans('migration_review.'.$side) }}:</strong> {{ $row->review_contacts[$side.'_name']??'–' }} · {{ $row->review_contacts[$side.'_email']??'–' }} · {{ $row->review_contacts[$side.'_mobile']??'–' }}</p>@endforeach
                </details>
                <p>{{ trans('migration_review.registration_help') }}</p>
                <a href="{{ \App\ClubUnio\Resources\RegistrationResource::getUrl('index',['tableAction'=>'applicant','tableActionRecord'=>$row->id,'tab'=>'all','filters'=>['status_id'=>['value'=>''],'team_season_id'=>['value'=>'']]]) }}" target="_blank" rel="noopener">{{ trans('migration_review.open_registration') }} ↗</a>
            @endif
        </article>
    @empty<p class="cu-workflow-section">{{ trans('migration_review.empty') }}</p>@endforelse
    </div>
    @if($report['total']>50)<div class="cu-workflow-pagination">
        <x-filament::button color="gray" :disabled="$reviewPage<=1" wire:click="$set('reviewPage',{{ max(1,$reviewPage-1) }})">{{ trans('workspace.previous') }}</x-filament::button>
        <span>{{ trans('workspace.page',['page'=>$reviewPage]) }}</span>
        <x-filament::button color="gray" :disabled="$reviewPage*50 >= $report['total']" wire:click="$set('reviewPage',{{ $reviewPage+1 }})">{{ trans('workspace.next') }}</x-filament::button>
    </div>@endif
</div>
</x-filament-panels::page>
