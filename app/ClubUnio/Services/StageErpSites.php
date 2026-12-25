<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class StageErpSites
{
    public static function binding(int $id): array
    {
        abort_unless($id > 0 && $id !== 253 && app()->environment('staging')
            && config('app.url') === 'https://stage.clubunio.com'
            && DB::connection('clubunio')->getDatabaseName() === 'clubunio_stage',404);
        $file = base_path('.stage-erp-sites/'.$id.'.json');
        abort_unless(is_file($file) && !is_link($file) && fileowner($file) === 0 && (fileperms($file) & 0027) === 0,404);
        $binding = json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
        $row = DB::connection('clubunio')->table('clubora.platform_erp_setup as s')
            ->join('clubora.tenants as t','t.id','=','s.tenant_id')
            ->where('s.tenant_id',$id)->first(['s.request_id','s.site','s.step','t.name','t.slug']);
        abort_unless($row && (int)$row->step >= 5 && $binding['tenant'] === $id && $row->slug === $binding['slug']
            && $row->name === $binding['company'] && $row->request_id === $binding['site']
            && (!$row->site || $row->site === $binding['site'])
            && $binding['origin'] === 'https://erp-'.$id.'-stage.clubunio.com',409);
        return $binding;
    }

    public static function origin(array $config, ?Tenant $tenant=null): string
    {
        if (!array_key_exists('stage_tenant',$config)) return app(ErpNextConfiguration::class)->origin();
        $id = $config['stage_tenant'];
        abort_unless(is_int($id) && (!$tenant || (int)$tenant->id === $id),409);
        $bound = self::binding($id);
        abort_unless($config['company'] === $bound['company'] && $config['stage_site'] === $bound['site']
            && hash_equals($bound['credential_hash'],hash('sha256',$config['api_key']."\0".$config['api_secret'])),409);
        return $bound['origin'];
    }
}
