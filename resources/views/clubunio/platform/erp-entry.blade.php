@if($tenant instanceof \App\ClubUnio\Models\Tenant && $tenant->exists && \App\ClubUnio\Services\PlatformErpSetup::available() && \Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubora.platform_erp_setup'))
<section class="platform-section cu-platform-card">
    <div class="platform-heading">
        <div><h2>{{ trans('erp_setup.title') }}</h2><p class="cu-platform-muted">{{ trans('erp_setup.optional') }}</p></div>
        <a class="button" href="{{ route('clubunio.platform.erp-setup',$tenant->id) }}">{{ trans('erp_setup.'.\App\ClubUnio\Services\PlatformErpSetup::status($tenant)) }}</a>
    </div>
</section>
@endif
