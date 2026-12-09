<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PlatformSubscriptions
{
    public function save(Account $actor, int $tenantId, array $input): void
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $data = Validator::make($input, [
            'revision'=>'required|integer|min:0', 'reason'=>'required|string|min:10|max:500',
            'status'=>'required|in:draft,active,cancelled', 'starts_on'=>'required|date_format:Y-m-d',
            'renews_on'=>'required|date_format:Y-m-d|after:starts_on',
            'cancellation_on'=>'nullable|date_format:Y-m-d|after_or_equal:starts_on',
            'package'=>'required|in:start,verein,club,large,custom', 'interval'=>'required|in:month,year',
            'currency'=>'required|in:CHF,EUR,USD', 'base_minor'=>'required|integer|min:0|max:100000000',
            'discount_bps'=>'required|integer|min:0|max:10000', 'member_limit'=>'nullable|integer|min:1|max:10000000',
            'modules'=>'nullable|array|max:30', 'modules.*'=>'string|regex:/^[a-z][a-z0-9_-]{0,49}$/D|distinct',
            'addons'=>'nullable|array|max:30', 'addons.*.label'=>'required|string|max:120',
            'addons.*.minor'=>'required|integer|min:0|max:100000000',
            'oneoffs'=>'nullable|array|max:30', 'oneoffs.*.label'=>'required|string|max:120',
            'oneoffs.*.minor'=>'required|integer|min:0|max:100000000',
        ], ['*'=>trans('platform_billing.invalid')])->validate();
        if ($data['status'] === 'cancelled' && empty($data['cancellation_on'])) {
            throw ValidationException::withMessages(['cancellation_on'=>trans('platform_billing.cancellation_required')]);
        }
        $db = DB::connection('clubunio');
        $db->transaction(function () use ($db,$actor,$tenantId,$data) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $old = $db->table('clubora.platform_subscriptions')->where('tenant_id',$tenantId)->lockForUpdate()->first();
            abort_unless((int)($old->revision ?? 0) === (int)$data['revision'],409,trans('platform_billing.stale'));
            $terms = array_intersect_key($data,array_flip(['package','interval','currency','base_minor','discount_bps','member_limit','modules','addons','oneoffs']));
            foreach (['modules','addons','oneoffs'] as $key) $terms[$key] = array_values($terms[$key] ?? []);
            $revision = (int)$data['revision']+1;
            $snapshot = ['revision'=>$revision,'status'=>$data['status'],'starts_on'=>$data['starts_on'],
                'renews_on'=>$data['renews_on'],'cancellation_on'=>$data['cancellation_on'] ?? null,'terms'=>$terms];
            $db->table('clubora.platform_subscriptions')->updateOrInsert(['tenant_id'=>$tenantId],
                [...array_diff_key($snapshot,['terms'=>true]),'terms'=>json_encode($terms,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            $db->table('clubora.platform_subscription_versions')->insert(['tenant_id'=>$tenantId,'revision'=>$revision,
                'actor_id'=>$actor->id,'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'reason'=>$data['reason']]);
            $this->audit($actor,$tenantId,'subscription.save',['revision'=>$revision,'reason'=>$data['reason']]);
        });
    }

    /** All amounts are integer minor units; discount applies only to recurring charges. */
    public function calculate(array $terms, bool $includeOneoffs): array
    {
        $gross = (int)$terms['base_minor'] + array_sum(array_column($terms['addons'] ?? [],'minor'));
        $discount = intdiv($gross * (int)$terms['discount_bps'] + 5000,10000);
        $oneoff = $includeOneoffs ? array_sum(array_column($terms['oneoffs'] ?? [],'minor')) : 0;
        return ['recurring_minor'=>$gross,'discount_minor'=>$discount,'oneoff_minor'=>$oneoff,'total_minor'=>$gross-$discount+$oneoff];
    }

    public function preview(Account $actor,int $tenantId,array $input): int
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $data = Validator::make($input,['revision'=>'required|integer|min:1','period_start'=>'required|date_format:Y-m-d',
            'include_oneoffs'=>'sometimes|boolean','reason'=>'required|string|min:10|max:500'],['*'=>trans('platform_billing.invalid')])->validate();
        $db = DB::connection('clubunio');
        return $db->transaction(function () use ($db,$actor,$tenantId,$data) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $subscription = $db->table('clubora.platform_subscriptions')->where('tenant_id',$tenantId)->lockForUpdate()->first();
            abort_unless($subscription,404);
            abort_unless((int)$subscription->revision === (int)$data['revision'],409,trans('platform_billing.stale'));
            $terms = json_decode($subscription->terms,true,512,JSON_THROW_ON_ERROR);
            $start = CarbonImmutable::parse($data['period_start']);
            $end = ($terms['interval']==='year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow())->subDay();
            if ($start->lt(CarbonImmutable::parse($subscription->starts_on)) || ($subscription->cancellation_on && $end->gt(CarbonImmutable::parse($subscription->cancellation_on)))) {
                throw ValidationException::withMessages(['period_start'=>trans('platform_billing.outside_contract')]);
            }
            $existing = $db->table('clubora.platform_billing_previews')->where('tenant_id',$tenantId)->where('period_start',$start->toDateString())->where('period_end',$end->toDateString())->first();
            if ($existing) {
                $saved=json_decode($existing->snapshot,true,512,JSON_THROW_ON_ERROR);
                abort_unless($existing->payment_status!=='void' && (int)$existing->subscription_revision===(int)$data['revision']
                    && (bool)$saved['includes_oneoffs']===!empty($data['include_oneoffs']),409,trans('platform_billing.period_exists'));
                return (int)$existing->id;
            }
            abort_if($db->table('clubora.platform_billing_previews')->where('tenant_id',$tenantId)->where('payment_status','!=','void')
                ->where('period_start','<=',$end->toDateString())->where('period_end','>=',$start->toDateString())->exists(),409,trans('platform_billing.overlap'));
            $oneoffs = !empty($data['include_oneoffs']);
            if ($oneoffs) {
                $charged = $db->table('clubora.platform_billing_previews')->where('tenant_id',$tenantId)->where('payment_status','!=','void')->get();
                abort_if($charged->contains(fn ($row)=>(bool)(json_decode($row->snapshot,true)['includes_oneoffs'] ?? false)),409,trans('platform_billing.oneoffs_used'));
            }
            $amounts = $this->calculate($terms,$oneoffs);
            $snapshot = ['terms'=>$terms,'amounts'=>$amounts,'includes_oneoffs'=>$oneoffs,'kind'=>'preview'];
            $id = $db->table('clubora.platform_billing_previews')->insertGetId(['tenant_id'=>$tenantId,'subscription_revision'=>$subscription->revision,
                'period_start'=>$start->toDateString(),'period_end'=>$end->toDateString(),'currency'=>$terms['currency'],
                'total_minor'=>$amounts['total_minor'],'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'actor_id'=>$actor->id]);
            $this->audit($actor,$tenantId,'subscription.preview',['preview_id'=>$id,'reason'=>$data['reason']]);
            return $id;
        });
    }

    public function payment(Account $actor,int $tenantId,int $previewId,array $input): void
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $data=Validator::make($input,['status'=>'required|in:unpaid,paid,void','expected_status'=>'required|in:unpaid,paid,void',
            'reason'=>'required|string|min:10|max:500'],['*'=>trans('platform_billing.invalid')])->validate();
        $db=DB::connection('clubunio');
        $db->transaction(function () use ($db,$actor,$tenantId,$previewId,$data) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $row=$db->table('clubora.platform_billing_previews')->where('tenant_id',$tenantId)->where('id',$previewId)->lockForUpdate()->first();
            abort_unless($row,404);
            abort_unless($row->payment_status===$data['expected_status'],409,trans('platform_billing.stale'));
            abort_if($row->payment_status==='void' && $data['status']!=='void',409);
            $db->table('clubora.platform_billing_previews')->where('id',$previewId)->update(['payment_status'=>$data['status']]);
            $this->audit($actor,$tenantId,'subscription.payment',['preview_id'=>$previewId,'before'=>$row->payment_status,'after'=>$data['status'],'reason'=>$data['reason']]);
        });
    }

    public function metrics(): array
    {
        $result=[];
        foreach (DB::connection('clubunio')->table('clubora.platform_subscriptions')->whereIn('status',['active','cancelled'])->where('starts_on','<=',today())->where(fn($q)=>$q->whereNull('cancellation_on')->orWhere('cancellation_on','>=',today()))->get() as $row) {
            $terms=json_decode($row->terms,true);
            $sum=$this->calculate($terms,false)['total_minor'];
            $currency=$terms['currency'];
            $result[$currency] ??= ['active'=>0,'mrr_minor'=>0,'unpaid_minor'=>0];
            $result[$currency]['active']++;
            $result[$currency]['mrr_minor'] += $terms['interval']==='year' ? intdiv($sum+6,12) : $sum;
        }
        foreach (DB::connection('clubunio')->table('clubora.platform_billing_previews')->where('payment_status','unpaid')->selectRaw('currency, sum(total_minor) as total')->groupBy('currency')->get() as $row) {
            $result[$row->currency] ??= ['active'=>0,'mrr_minor'=>0,'unpaid_minor'=>0];
            $result[$row->currency]['unpaid_minor']=(int)$row->total;
        }
        return $result;
    }

    private function audit(Account $actor,int $tenant,string $action,array $details): void
    {
        DB::connection('clubunio')->table('clubora.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$tenant,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR)]);
    }
}
