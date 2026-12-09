@if(($data['capabilities']['request_create'] ?? false) || ($data['capabilities']['request_manage'] ?? false))
    <x-filament::button tag="a" color="gray" icon="heroicon-o-calendar-days"
        :href="$this->guard === 'portal'
            ? route('clubunio.portal.clubhouse.requests', ['tenant' => $tenant->slug])
            : \App\ClubUnio\Pages\ClubhouseRequests::getUrl(['tenant' => $tenant->slug])">
        {{ trans('clubhouse_requests.title') }}
    </x-filament::button>
@endif
