<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account,Tenant};
use Illuminate\Support\Facades\DB;

final class OwnerErpNextCustomers
{
    public function __construct(private OwnerErpNextClient $client) {}
    public function ready(): bool { return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.platform_erpnext_customers'); }
    public function row(int $tenant): ?object { return $this->ready() ? DB::connection('clubunio')->table('clubora.platform_erpnext_customers')->where('tenant_id',$tenant)->first() : null; }

    public function ensure(Account $actor, int $tenantId, string $reason): object
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($this->ready(),503,trans('owner_erpnext.unavailable'));
        abort_unless(mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 500,422,trans('owner_erpnext.reason'));
        $origin = $this->client->origin(); $ref = $this->client->reference('tenant',$tenantId);
        $db = DB::connection('clubunio');
        $tenant = $db->transaction(function () use ($db,$actor,$tenantId,$origin,$ref) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $old = $this->row($tenantId);
            abort_if($old && ($old->origin !== $origin || $old->reference !== $ref),409,trans('owner_erpnext.target_changed'));
            $db->table('clubora.platform_erpnext_customers')->insertOrIgnore(['tenant_id'=>$tenantId,'origin'=>$origin,'reference'=>$ref,'actor_id'=>$actor->id]);
            return $tenant;
        });
        try {
            $existing=$this->row($tenantId);
            if ($existing->customer_id) $remote=$this->client->get('Customer',$existing->customer_id);
            else {
                $rows = $this->client->find('Customer',[['custom_clubunio_owner_reference','=',$ref]],['name','custom_clubunio_owner_reference']);
                abort_if(count($rows)>1,409,trans('owner_erpnext.review'));
                $remote = $rows[0] ?? $this->client->create('Customer',['customer_name'=>$tenant->name,'customer_type'=>'Company',
                    'customer_group'=>config('clubunio-owner-erpnext.customer_group'),'territory'=>config('clubunio-owner-erpnext.territory'),
                    'custom_clubunio_owner_reference'=>$ref]);
            }
            abort_unless(is_string($remote['name']??null) && $remote['name']!=='' && mb_strlen($remote['name'])<=140 && ($remote['custom_clubunio_owner_reference']??null)===$ref,409,trans('owner_erpnext.review'));
            $db->transaction(function () use ($db,$tenantId,$origin,$ref,$remote,$actor,$reason) {
                app(PlatformAdministrationService::class)->authorize($actor,true);
                $row=$db->table('clubora.platform_erpnext_customers')->where('tenant_id',$tenantId)->lockForUpdate()->first();
                abort_unless($row && $row->origin===$origin && $row->reference===$ref && (!$row->customer_id || $row->customer_id===$remote['name']),409,trans('owner_erpnext.review'));
                $db->table('clubora.platform_erpnext_customers')->where('tenant_id',$tenantId)->update(['customer_id'=>$remote['name'],'status'=>'linked','updated_at'=>now()]);
                $db->table('clubora.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$tenantId,'action'=>'erpnext.customer.link',
                    'details'=>json_encode(['customer'=>$remote['name'],'reason'=>$reason],JSON_THROW_ON_ERROR)]);
            });
        } catch (\Throwable $e) {
            $db->table('clubora.platform_erpnext_customers')->where('tenant_id',$tenantId)->update(['status'=>'attention','updated_at'=>now()]);
            throw $e;
        }
        return $this->row($tenantId);
    }
}
