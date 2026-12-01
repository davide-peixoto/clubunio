<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\{DB,Http};

class PlatformTelemetryCollector
{
    public function collect(): array
    {
        $values=array_fill_keys(['cpu_percent','load_1m','cpu_cores','memory_percent','disk_percent','host_uptime_seconds','fpm_available','fpm_listen_queue','fpm_active_processes','db_available','db_latency_ms','db_connections','queue_support_depth','queue_push_depth'],null);
        if (PHP_OS_FAMILY==='Linux') {
            $before=$this->cpuCounters((string)@file_get_contents('/proc/stat'));
            usleep(120000);
            $after=$this->cpuCounters((string)@file_get_contents('/proc/stat'));
            if ($before && $after && ($total=$after['total']-$before['total'])>0) {
                $idle=$after['idle']-$before['idle'];
                if ($idle>=0 && $idle<=$total) $values['cpu_percent']=round(100*($total-$idle)/$total,2);
            }
            $values['cpu_cores']=max(1,preg_match_all('/^cpu[0-9]+\s/m',(string)@file_get_contents('/proc/stat')));
            $load=sys_getloadavg();
            $values['load_1m']=$load===false?null:(float)$load[0];
            $mem=(string)@file_get_contents('/proc/meminfo');
            if (preg_match('/MemTotal:\s+(\d+)/',$mem,$total) && preg_match('/MemAvailable:\s+(\d+)/',$mem,$available) && (int)$total[1]>0) $values['memory_percent']=round(100*(1-(int)$available[1]/(int)$total[1]),2);
            $uptime=explode(' ',trim((string)@file_get_contents('/proc/uptime')))[0];
            if (is_numeric($uptime)) $values['host_uptime_seconds']=(float)$uptime;
        }
        $disk=config('clubunio-monitoring.disk_path',base_path());
        $total=@disk_total_space($disk); $free=@disk_free_space($disk);
        if ($total!==false && $free!==false && $total>0) $values['disk_percent']=round(100*(1-$free/$total),2);
        $fpm=config('clubunio-monitoring.fpm_status_url');
        if (is_string($fpm) && preg_match('~\Ahttp://127\.0\.0\.1(?::[0-9]{1,5})?/[a-zA-Z0-9/_-]+\?json\z~D',$fpm)) {
            $values['fpm_available']=0;
            try {
                $response=Http::connectTimeout(1)->timeout(2)->withoutRedirecting()->get($fpm);
                $data=$response->json();
                if ($response->ok() && is_array($data) && isset($data['pool'],$data['active processes'],$data['listen queue'])) {
                    $values['fpm_available']=1;
                    $values['fpm_listen_queue']=max(0,(int)$data['listen queue']);
                    $values['fpm_active_processes']=max(0,(int)$data['active processes']);
                }
            } catch (\Throwable) { /* Fixed numeric outcome only; never persist response bodies. */ }
        }
        $start=hrtime(true); $values['db_available']=0;
        try {
            $db=DB::connection('clubunio'); $db->selectOne('SELECT 1 AS probe');
            $values['db_available']=1; $values['db_latency_ms']=round((hrtime(true)-$start)/1000000,2);
        } catch (\Throwable) { /* A failed DB probe has no query/connection details in the sample. */ }
        if ($values['db_available']===1) {
            try { if ($db->getDriverName()==='pgsql') $values['db_connections']=(int)$db->selectOne('SELECT count(*) AS total FROM pg_stat_activity WHERE datname = current_database()')->total; } catch (\Throwable) {}
            try { if ($db->getSchemaBuilder()->hasTable('clubora.support_jobs')) $values['queue_support_depth']=$db->table('clubora.support_jobs')->count(); } catch (\Throwable) {}
            try { if ($db->getSchemaBuilder()->hasTable('clubora.mobile_push_outbox')) $values['queue_push_depth']=$db->table('clubora.mobile_push_outbox')->where('state','pending')->count(); } catch (\Throwable) {}
        }
        return $values;
    }

    public function cpuCounters(string $stat): ?array
    {
        if (!preg_match('/^cpu\s+([0-9 ]+)/m',$stat,$match)) return null;
        $parts=array_map('intval',preg_split('/\s+/',trim($match[1])));
        if (count($parts)<4) return null;
        // guest/guest_nice are already included in user/nice; count only the first eight fields.
        return ['total'=>array_sum(array_slice($parts,0,8)),'idle'=>$parts[3]+($parts[4]??0)];
    }
}
