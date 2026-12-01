<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

final class PlatformMonitoring
{
    public const METRICS=[
        'cpu_percent'=>'percent','load_1m'=>'load','cpu_cores'=>'count','memory_percent'=>'percent','disk_percent'=>'percent',
        'host_uptime_seconds'=>'seconds','fpm_available'=>'boolean','fpm_listen_queue'=>'count','fpm_active_processes'=>'count',
        'db_available'=>'boolean','db_latency_ms'=>'ms','db_connections'=>'count','queue_support_depth'=>'count','queue_push_depth'=>'count',
        'https_available'=>'boolean','https_latency_ms'=>'ms',
    ];

    public function ready(): bool { return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.platform_monitor_batches'); }

    public function source(string $source): array
    {
        $config=config('clubunio-monitoring.sources.'.$source);
        abort_unless(config('clubunio-monitoring.enabled') && is_array($config) && !empty($config['enabled']),403);
        return $config;
    }

    public function record(string $source,array $input): bool
    {
        $spec=$this->source($source);
        abort_unless($this->ready(),503);
        $data=Validator::make($input,['id'=>'required|uuid','observed_at'=>'required|date',
            'metrics'=>'required|array|min:1|max:20','metrics.*'=>'nullable|numeric|min:0|max:1000000000000'],['*'=>trans('platform_monitoring.invalid')])->validate();
        $allowed=$spec['kind']==='external' ? ['https_available','https_latency_ms'] : array_diff(array_keys(self::METRICS),['https_available','https_latency_ms']);
        abort_if(array_diff(array_keys($data['metrics']),$allowed),422);
        if ($spec['kind']==='external') abort_unless(array_key_exists('https_available',$data['metrics']) && in_array($data['metrics']['https_available'],[0,1],true),422);
        $time=CarbonImmutable::parse($data['observed_at'])->utc();
        abort_if($time->gt(now()->addSeconds(30)) || $time->lt(now()->subDays(7)),422);
        foreach ($data['metrics'] as $metric=>$value) {
            abort_if($value!==null && (!is_finite((float)$value) || (self::METRICS[$metric]==='percent' && $value>100)),422);
            if ($value!==null && self::METRICS[$metric]==='boolean') abort_unless(in_array($value,[0,1],true),422);
        }
        ksort($data['metrics']);
        $fingerprint=hash('sha256',json_encode([$source,$time->toIso8601String(),$data['metrics']],JSON_THROW_ON_ERROR));
        $db=DB::connection('clubunio');
        return $db->transaction(function () use ($db,$source,$spec,$data,$time,$fingerprint) {
            $environment=$spec['environment'];
            $this->state($environment,$source,'source_stale');
            $db->table('clubora.platform_monitor_states')->where(['environment'=>$environment,'source'=>$source,'metric'=>'source_stale'])->lockForUpdate()->first();
            $existing=$db->table('clubora.platform_monitor_batches')->where('id',$data['id'])->first();
            if ($existing) { abort_unless(hash_equals($existing->fingerprint,$fingerprint),409); return false; }
            $db->table('clubora.platform_monitor_batches')->insert(['id'=>$data['id'],'source'=>$source,'environment'=>$environment,
                'observed_at'=>$time,'received_at'=>now(),'fingerprint'=>$fingerprint]);
            foreach ($data['metrics'] as $metric=>$value) {
                $failed=$this->failed($metric,$value);
                $db->table('clubora.platform_monitor_samples')->insert(['batch_id'=>$data['id'],'source'=>$source,'environment'=>$environment,
                    'metric'=>$metric,'value'=>$value,'state'=>$value===null?'unknown':($failed?'failed':'ok'),'observed_at'=>$time]);
                $this->advance($environment,$source,$metric,$value,$failed,$time);
            }
            $this->advance($environment,$source,'source_stale',0,false,$time);
            return true;
        });
    }

    private function failed(string $metric,mixed $value): ?bool
    {
        if ($value===null) return null;
        if (self::METRICS[$metric]==='boolean') return (float)$value<1;
        $threshold=config('clubunio-monitoring.thresholds.'.$metric);
        return $threshold===null ? false : (float)$value>=(float)$threshold;
    }

    private function state(string $environment,string $source,string $metric): void
    {
        DB::connection('clubunio')->table('clubora.platform_monitor_states')->insertOrIgnore([
            'environment'=>$environment,'source'=>$source,'metric'=>$metric,'last_seen'=>null,'last_value'=>null,'registered_at'=>now(),'bad_count'=>0,'good_count'=>0,'active_alert_id'=>null]);
    }

    private function advance(string $environment,string $source,string $metric,mixed $value,?bool $failed,CarbonImmutable $time,bool $stale=false): void
    {
        $db=DB::connection('clubunio'); $key=compact('environment','source','metric');
        $this->state($environment,$source,$metric);
        $row=$db->table('clubora.platform_monitor_states')->where($key)->lockForUpdate()->first();
        if (!$stale && $row->last_seen && CarbonImmutable::parse($row->last_seen)->gte($time)) return;
        $bad=$failed===true?(int)$row->bad_count+1:0;
        $good=$failed===false?(int)$row->good_count+1:0;
        $active=$row->active_alert_id;
        $threshold=$metric==='source_stale' ? config('clubunio-monitoring.stale_seconds',180) : (config('clubunio-monitoring.thresholds.'.$metric) ?? (str_ends_with($metric,'available')?1:null));
        if (!$active && $failed===true && ($stale || $bad>=max(1,(int)config('clubunio-monitoring.open_after',3)))) {
            $active=$db->table('clubora.platform_monitor_alerts')->insertGetId([...$key,'state'=>'active','value'=>$value,'threshold'=>$threshold,'opened_at'=>$time]);
            $db->table('clubora.platform_monitor_notifications')->insert(['alert_id'=>$active,'kind'=>'opened','created_at'=>now()]);
        } elseif ($active && $failed===false && $good>=max(1,(int)config('clubunio-monitoring.resolve_after',2))) {
            $db->table('clubora.platform_monitor_alerts')->where('id',$active)->update(['state'=>'resolved','resolved_at'=>$time,'value'=>$value]);
            $db->table('clubora.platform_monitor_notifications')->insertOrIgnore(['alert_id'=>$active,'kind'=>'resolved','created_at'=>now()]);
            $active=null;
        } elseif ($active && $failed!==null) $db->table('clubora.platform_monitor_alerts')->where('id',$active)->update(['value'=>$value]);
        $update=['last_value'=>$value,'bad_count'=>$bad,'good_count'=>$good,'active_alert_id'=>$active];
        if (!$stale) $update['last_seen']=$time;
        $db->table('clubora.platform_monitor_states')->where($key)->update($update);
    }

    public function evaluateStale(): int
    {
        if (!config('clubunio-monitoring.enabled') || !$this->ready()) return 0;
        $count=0; $db=DB::connection('clubunio');
        foreach ((array)config('clubunio-monitoring.sources',[]) as $source=>$spec) {
            if (empty($spec['enabled'])) continue;
            $environment=$spec['environment'];
            $db->transaction(function () use ($db,$source,$environment,&$count) {
                $this->state($environment,$source,'source_stale');
                $row=$db->table('clubora.platform_monitor_states')->where(['environment'=>$environment,'source'=>$source,'metric'=>'source_stale'])->lockForUpdate()->first();
                $latest=$db->table('clubora.platform_monitor_batches')->where('environment',$environment)->where('source',$source)->max('observed_at');
                // Never-seen collectors get their own missing-collector alarm after a grace
                // period; this is not counted as a public-site failure in availability.
                $age=max(0,now()->timestamp-CarbonImmutable::parse($latest ?? $row->registered_at)->timestamp);
                if ($age>(int)config('clubunio-monitoring.stale_seconds',180)) {
                    $this->advance($environment,$source,'source_stale',$age,true,CarbonImmutable::now(),true); $count++;
                }
            });
        }
        return $count;
    }

    public function acknowledge(Account $actor,int $id): void
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        DB::connection('clubunio')->transaction(function () use ($actor,$id) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $db=DB::connection('clubunio'); $row=$db->table('clubora.platform_monitor_alerts')->where('id',$id)->lockForUpdate()->first();
            abort_unless($row,404);
            if (!$row->acknowledged_at) {
                $db->table('clubora.platform_monitor_alerts')->where('id',$id)->update(['acknowledged_at'=>now(),'acknowledged_by'=>$actor->id]);
                $db->table('clubora.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>null,'action'=>'monitoring.ack',
                    'details'=>json_encode(['alert_id'=>$id],JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function snapshot(string $environment,int $hours=24): array
    {
        $result=['as_of'=>now()->toIso8601String(),'environment'=>$environment,'window_hours'=>$hours,'ready'=>$this->ready(),
            'latest'=>[],'series'=>[],'availability'=>['expected'=>0,'observed'=>0,'successful'=>0,'failed'=>0,'coverage_percent'=>null,'availability_percent'=>null],
            'alerts'=>[],'thresholds'=>config('clubunio-monitoring.thresholds',[]),'sources'=>[]];
        foreach ((array)config('clubunio-monitoring.sources',[]) as $source=>$spec) if ($spec['environment']===$environment && !empty($spec['enabled'])) $result['sources'][]=['source'=>$source,'kind'=>$spec['kind']];
        if (!$result['ready']) return $result;
        $db=DB::connection('clubunio'); $since=now()->subHours($hours);
        $states=$db->table('clubora.platform_monitor_states')->where('environment',$environment)->where('metric','!=','source_stale')->get();
        foreach ($states as $state) {
            $stale=!$state->last_seen || CarbonImmutable::parse($state->last_seen)->lt(now()->subSeconds(config('clubunio-monitoring.stale_seconds',180)));
            $result['latest'][]=['source'=>$state->source,'metric'=>$state->metric,'value'=>$state->last_value===null?null:(float)$state->last_value,
                'unit'=>self::METRICS[$state->metric]??'count','state'=>$stale?'stale':($state->last_value===null?'unknown':($this->failed($state->metric,$state->last_value)?'failed':'ok')),
                'observed_at'=>$state->last_seen,'stale'=>$stale];
        }
        // Bound both the database read and response size. Buckets preserve the worst
        // observed value (minimum for reachability, maximum for resource pressure).
        $rows=$db->table('clubora.platform_monitor_samples')->where('environment',$environment)->where('observed_at','>=',$since)
            ->orderBy('observed_at')->limit(100000)->get(['source','metric','observed_at','value','state']);
        $groups=[]; $resolution=max(60,(int)ceil($hours*3600/240));
        foreach ($rows as $row) {
            $key=$row->source.':'.$row->metric;
            $minimum=(self::METRICS[$row->metric]??'')==='boolean';
            $groups[$key]??=['source'=>$row->source,'metric'=>$row->metric,'unit'=>self::METRICS[$row->metric]??'count',
                'resolution_seconds'=>$resolution,'aggregation'=>$minimum?'min':'max','points'=>[]];
            $bucket=(int)floor(CarbonImmutable::parse($row->observed_at)->timestamp/$resolution);
            $point=$groups[$key]['points'][$bucket]??null;
            if ($point===null || ($row->value!==null && ($point['value']===null || ($minimum ? (float)$row->value<$point['value'] : (float)$row->value>$point['value'])))) {
                $groups[$key]['points'][$bucket]=['at'=>$row->observed_at,'value'=>$row->value===null?null:(float)$row->value,'state'=>$row->state];
            }
        }
        foreach ($groups as &$group) $group['points']=array_values($group['points']);
        unset($group);
        $result['series']=array_values($groups);
        $result['availability']=$this->availability($environment,$hours);
        $result['alerts']=$db->table('clubora.platform_monitor_alerts')->where('environment',$environment)->orderByRaw("CASE WHEN state='active' THEN 0 ELSE 1 END")
            ->orderByDesc('id')->limit(100)->get()->map(fn($row)=>(array)$row)->all();
        return $result;
    }

    public function availability(string $environment,int $hours): array
    {
        $expected=(int)ceil($hours*3600/max(10,(int)config('clubunio-monitoring.interval_seconds',60)));
        $rows=DB::connection('clubunio')->table('clubora.platform_monitor_samples')->where('environment',$environment)->where('metric','https_available')
            ->where('observed_at','>=',now()->subHours($hours))->whereNotNull('value')->orderBy('observed_at')->get();
        $slots=[];
        foreach ($rows as $row) $slots[(int)floor(CarbonImmutable::parse($row->observed_at)->timestamp/max(10,(int)config('clubunio-monitoring.interval_seconds',60)))]=(float)$row->value;
        $observed=count($slots); $success=count(array_filter($slots,fn($value)=>$value===1.0));
        return ['expected'=>$expected,'observed'=>$observed,'successful'=>$success,'failed'=>$observed-$success,
            'coverage_percent'=>round(100*min($expected,$observed)/max(1,$expected),2),
            'availability_percent'=>$observed?round(100*$success/$observed,3):null];
    }

    public function prune(): int
    {
        $db=DB::connection('clubunio'); $before=now()->subDays(max(7,(int)config('clubunio-monitoring.retention_days',30)));
        return $db->transaction(function () use ($db,$before) {
            $count=$db->table('clubora.platform_monitor_samples')->where('observed_at','<',$before)->delete();
            $db->table('clubora.platform_monitor_batches')->where('observed_at','<',$before)->delete(); return $count;
        });
    }
}
