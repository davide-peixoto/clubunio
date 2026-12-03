<?php
namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{ClubhouseMenuImages,TenantDomainService};

final class ClubhouseMenuImageController
{
    public function show(Tenant $tenant,string $image)
    {
        $this->domain($tenant);
        return $this->response(app(ClubhouseMenuImages::class)->publicBytes($tenant,$image),false);
    }
    public function preview(Tenant $tenant,string $image)
    {
        $this->domain($tenant);$actor=auth('clubunio')->user() ?? auth('portal')->user();abort_unless($actor,403);
        $service=app(ClubhouseMenuImages::class);$service->preview($actor,$tenant,$image);
        return $this->response($service->bytes($tenant,$image),true);
    }
    private function domain(Tenant $tenant): void
    {
        $bound=app(TenantDomainService::class)->current();abort_if($bound && !$bound->is($tenant),404);
    }
    private function response(string $bytes,bool $private)
    {
        return response($bytes)->header('Content-Type','image/png')->header('Cache-Control',$private?'private, no-store':'no-store')
            ->header('X-Content-Type-Options','nosniff')->header('Content-Security-Policy',"default-src 'none'; sandbox");
    }
}
