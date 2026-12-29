<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema, Validator};

/** Organization accounting, never project inference credentials or estimated token costs. */
final class PlatformOpenAiCosts
{
    // Keep provider precision until the final micro-USD rounding. The signed
    // normalized total still fits the existing varchar(100) column.
    private const USD_SCALE = 64;
    private const CONNECTION = 'clubora.platform_openai_costs_connection';
    private const STATEMENTS = 'clubora.platform_openai_cost_statements';
    private const ORIGIN = 'https://api.openai.com';
    private function db() { return DB::connection('clubunio'); }
    private function authorize(Account $actor, bool $lock = false): void
    {
        abort_if(request()->attributes->has('clubunio_impersonation') || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)),403);
        app(PlatformAdministrationService::class)->authorize($actor,$lock);
    }
    public function ready(): bool
    {
        return Schema::connection('clubunio')->hasTable(self::CONNECTION) && Schema::connection('clubunio')->hasTable(self::STATEMENTS);
    }
    public function summary(Account $actor): array
    {
        $this->authorize($actor);
        if (!$this->ready()) return ['ready'=>false,'enabled'=>false,'key_present'=>false,'revision'=>0];
        $row=$this->db()->table(self::CONNECTION)->where('id',1)->first();
        return ['ready'=>true,'enabled'=>(bool)($row->enabled??false),'key_present'=>!empty($row->encrypted_key),'revision'=>(int)($row->revision??0)];
    }
    public function save(Account $actor, array $input): void
    {
        $this->authorize($actor); abort_unless($this->ready(),503);
        $data=Validator::make($input,['admin_key'=>'nullable|string|max:2048','enabled'=>'required|boolean','revision'=>'required|integer|min:0'])->validate();
        $key=trim($data['admin_key']??'');
        // Dedicated administrative credential only. No ordinary project-key fallback.
        abort_if($key!=='' && !preg_match('/\Ask-admin[-_A-Za-z0-9]{10,2000}\z/D',$key),422);
        $this->db()->transaction(function () use ($actor,$data,$key): void {
            Account::withoutGlobalScopes()->orderBy('id')->lockForUpdate()->firstOrFail();
            $this->authorize($actor,true);
            $old=$this->db()->table(self::CONNECTION)->where('id',1)->lockForUpdate()->first();
            abort_unless((int)($old->revision??0)===(int)$data['revision'],409);
            abort_if($data['enabled'] && $key==='' && empty($old->encrypted_key),422);
            $this->db()->table(self::CONNECTION)->updateOrInsert(['id'=>1],[
                'encrypted_key'=>$key!==''?Crypt::encryptString($key):($old->encrypted_key??null),
                'key_hash'=>$key!==''?hash('sha256',$key):($old->key_hash??null), 'enabled'=>$data['enabled'],
                'revision'=>$data['revision']+1,'actor_id'=>$actor->id,'updated_at'=>now()]);
        });
    }
    private function credentials(): array
    {
        abort_unless($this->ready(),503);
        $row=$this->db()->table(self::CONNECTION)->where('id',1)->first();
        abort_unless($row && $row->enabled && $row->encrypted_key && $row->key_hash,503);
        $key=Crypt::decryptString($row->encrypted_key);
        abort_unless(preg_match('/\Ask-admin[-_A-Za-z0-9]{10,2000}\z/D',$key) && hash_equals($row->key_hash,hash('sha256',$key)),503);
        return ['key'=>$key,'hash'=>$row->key_hash,'revision'=>(int)$row->revision];
    }
    private function revalidate(Account $actor,array $credentials): void
    {
        $this->authorize($actor);
        $current=$this->credentials();
        abort_unless($current['revision']===$credentials['revision'] && hash_equals($current['hash'],$credentials['hash']),409);
    }
    private function project(Tenant $tenant): object
    {
        $row=$this->db()->table('clubora.tenant_ai_connections')->where('tenant_id',$tenant->id)->first();
        abort_unless($row && preg_match('/\Aproj_[A-Za-z0-9_-]{1,90}\z/D',(string)$row->project_id),409);
        return $row;
    }
    private function period(string $month): array
    {
        Validator::make(['month'=>$month],['month'=>'required|date_format:Y-m'])->validate();
        $start=CarbonImmutable::createFromFormat('!Y-m',$month,'UTC');
        abort_unless($start && $start->year>=2000 && $start->year<=2100 && $start->lt(CarbonImmutable::now('UTC')),422);
        $finish=$start->addMonth(); $end=min($finish->timestamp,CarbonImmutable::now('UTC')->timestamp);
        return [$start->timestamp,$end,$end===$finish->timestamp];
    }
    /** Keep JSON number lexemes as strings, including sub-micro-USD charges and credits. */
    private function decode(string $body): array
    {
        abort_unless(strlen($body)>0 && strlen($body)<=8*1024*1024,502);
        $out=''; $length=strlen($body); $containers=[];
        for ($i=0;$i<$length;) {
            if ($body[$i]==='"') {
                $start=$i++;
                while ($i<$length) { if ($body[$i]==='\\') { $i+=2; continue; } if ($body[$i++]==='"') break; }
                $token=substr($body,$start,$i-$start); $next=$i;
                while ($next<$length && ctype_space($body[$next])) $next++;
                if (($body[$next]??null)===':') {
                    $index=count($containers)-1;
                    abort_unless($index>=0 && $containers[$index]['type']==='{',502);
                    try { $key=json_decode($token,true,64,JSON_THROW_ON_ERROR); } catch (\Throwable) { abort(502); }
                    abort_unless(is_string($key) && !isset($containers[$index]['keys'][$key]),502);
                    $containers[$index]['keys'][$key]=true;
                }
                $out.=$token; continue;
            }
            if ($body[$i]==='-' || ctype_digit($body[$i])) {
                abort_unless(preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/A',$body,$match,0,$i),502);
                $out.=json_encode($match[0],JSON_THROW_ON_ERROR); $i+=strlen($match[0]); continue;
            }
            if ($body[$i]==='{' || $body[$i]==='[') $containers[]=['type'=>$body[$i],'keys'=>[]];
            elseif ($body[$i]==='}' || $body[$i]===']') array_pop($containers);
            $out.=$body[$i++];
        }
        try { $value=json_decode($out,true,64,JSON_THROW_ON_ERROR); } catch (\Throwable) { abort(502); }
        abort_unless(is_array($value),502); return $value;
    }
    private function request(Account $actor,array $credentials,string $path,array $query=[]): array
    {
        $this->revalidate($actor,$credentials);
        abort_unless($path==='/v1/organization/costs' || preg_match('~\A/v1/organization/projects/proj_[A-Za-z0-9_-]{1,90}\z~D',$path),422);
        $pairs=[];
        foreach ($query as $name=>$value) foreach (is_array($value)?$value:[$value] as $entry) $pairs[]=rawurlencode($name).'='.rawurlencode((string)$entry);
        $response=Http::withToken($credentials['key'])->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
            ->get(self::ORIGIN.$path.($pairs?'?'.implode('&',$pairs):''));
        abort_unless($response->status()===200,502);
        $this->revalidate($actor,$credentials);
        return $this->decode($response->body());
    }
    private function integer(mixed $value): int
    {
        abort_unless(is_string($value) && preg_match('/\A[0-9]{1,12}\z/D',$value),502);
        return (int)$value;
    }
    private function usd(string $value): string
    {
        abort_unless(strlen($value)<=100 && preg_match('/\A(-?)([0-9]+)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]{1,4}))?\z/D',$value,$m),502);
        $digits=$m[2].($m[3]??'');
        // A zero mantissa is exact at any scale, including e.g. 0E-1000.
        if (trim($digits,'0')==='') return '0';
        $point=strlen($m[2])+(int)($m[4]??0);
        abort_unless($point>=1-self::USD_SCALE && $point<=strlen($digits)+10,502);
        if ($point<0) { $digits=str_repeat('0',-$point).$digits; $point=0; }
        if ($point>strlen($digits)) $digits.=str_repeat('0',$point-strlen($digits));
        $whole=ltrim(substr($digits,0,$point),'0')?:'0'; $fraction=rtrim(substr($digits,$point),'0');
        abort_unless(strlen($whole)<=10 && strlen($fraction)<=self::USD_SCALE,502);
        return (($whole!=='0'||$fraction!=='')?$m[1]:'').$whole.($fraction!==''?'.'.$fraction:'');
    }
    private function add(string $left,string $right): string
    {
        $parts=function (string $value): array {
            $negative=str_starts_with($value,'-'); [$whole,$fraction]=array_pad(explode('.',ltrim($value,'-'),2),2,'');
            return [$negative,ltrim($whole.str_pad($fraction,self::USD_SCALE,'0'),'0')?:'0'];
        };
        [$ln,$l]=$parts($left); [$rn,$r]=$parts($right);
        $same=$ln===$rn;
        $compare=strlen($l)<=>strlen($r); if (!$compare) $compare=strcmp($l,$r);
        if ($ln!==$rn && $compare<0) { [$l,$r]=[$r,$l]; $ln=$rn; }
        $l=strrev($l); $r=strrev($r); $carry=0; $result='';
        for ($i=0;$i<max(strlen($l),strlen($r));$i++) {
            $value=(int)($l[$i]??0)+($same?(int)($r[$i]??0):-(int)($r[$i]??0))+$carry;
            if ($same) { $result.=($value%10); $carry=intdiv($value,10); }
            else { $carry=$value<0?-1:0; $result.=($value<0?$value+10:$value); }
        }
        if ($same && $carry) $result.=$carry;
        $result=str_pad(strrev($result),self::USD_SCALE+1,'0',STR_PAD_LEFT);
        return $this->usd(($ln?'-':'').substr($result,0,-self::USD_SCALE).'.'.substr($result,-self::USD_SCALE));
    }
    private function micro(string $usd): int
    {
        [$whole,$fraction]=array_pad(explode('.',ltrim($usd,'-'),2),2,'');
        $value=(int)$whole*1000000+(int)substr(str_pad($fraction,6,'0'),0,6);
        if ((int)($fraction[6]??0)>=5) $value++;
        return str_starts_with($usd,'-')?-$value:$value;
    }
    public function statements(Account $actor,int $tenantId,string $month): array
    {
        $this->authorize($actor); if (!$this->ready()) return [];
        Validator::make(['month'=>$month],['month'=>'required|date_format:Y-m'])->validate();
        $query=$this->db()->table(self::STATEMENTS)->where('tenant_id',$tenantId)->where('month',$month)->orderByDesc('id')->limit(100)
            ->select(['id','tenant_id','month','project_id','currency','total_usd','total_microusd','has_credits','fingerprint','created_at']);
        $query->selectRaw($this->db()->getDriverName()==='pgsql' ? "snapshot->>'complete_month' as complete_month_raw" : "json_extract(snapshot, '$.complete_month') as complete_month_raw");
        return $query->get()->map(function ($row) {
            $row->complete_month=in_array($row->complete_month_raw,[true,1,'1','true'],true); unset($row->complete_month_raw); return $row;
        })->all();
    }
    public function fetch(Account $actor,Tenant $tenant,string $month): object
    {
        $this->authorize($actor); $credentials=$this->credentials(); $project=$this->project($tenant);
        [$start,$end,$complete]=$this->period($month);
        // A wrong-organization key may otherwise return a misleading empty Costs response.
        $identity=$this->request($actor,$credentials,'/v1/organization/projects/'.$project->project_id);
        abort_unless(($identity['id']??null)===$project->project_id,502);
        $query=['start_time'=>$start,'end_time'=>$end,'bucket_width'=>'1d','limit'=>31,
            'project_ids'=>[$project->project_id],'group_by'=>['project_id','line_item']];
        $rows=[]; $buckets=[]; $cursors=[]; $hashes=[]; $bytes=0; $total='0'; $credits=false;
        for ($page=0;$page<32;$page++) {
            $data=$this->request($actor,$credentials,'/v1/organization/costs',$query);
            abort_unless(($data['object']??null)==='page' && is_array($data['data']??null) && array_is_list($data['data'])
                && count($data['data'])<=180 && is_bool($data['has_more']??null),502);
            $hashes[]=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR)); $bytes+=strlen(json_encode($data)); abort_if($bytes>16*1024*1024,502);
            foreach ($data['data'] as $bucket) {
                abort_unless(($bucket['object']??null)==='bucket' && is_array($bucket['results']??null) && array_is_list($bucket['results']) && count($bucket['results'])<=20000,502);
                $from=$this->integer($bucket['start_time']??null); $until=$this->integer($bucket['end_time']??null);
                abort_unless($from>=$start && $from<$end && ($from-$start)%86400===0
                    && ($until===min($from+86400,$end) || (!$complete && $from+86400>=$end && $until===$from+86400)) && !isset($buckets[$from]),502);
                $buckets[$from]=$until;
                foreach ($bucket['results'] as $result) {
                    abort_unless(($result['object']??null)==='organization.costs.result' && ($result['project_id']??null)===$project->project_id
                        && is_array($result['amount']??null) && ($result['amount']['currency']??null)==='usd'
                        && is_string($result['amount']['value']??null) && array_key_exists('line_item',$result)
                        && ($result['line_item']===null || (is_string($result['line_item']) && strlen($result['line_item'])<=500)),502);
                    $amount=$this->usd($result['amount']['value']); $line=$result['line_item']; $key=$from.'|'.json_encode($line);
                    abort_if(isset($rows[$key]) || count($rows)>=100000,502);
                    $rows[$key]=['start_time'=>$from,'end_time'=>$until,'project_id'=>$project->project_id,'line_item'=>$line,'amount_usd'=>$amount];
                    $total=$this->add($total,$amount); $credits=$credits||str_starts_with($amount,'-');
                }
            }
            $next=$data['next_page']??null;
            if (!$data['has_more']) { abort_unless($next===null || $next==='',502); break; }
            abort_unless($page<31 && count($data['data'])>0 && is_string($next) && preg_match('/\A[A-Za-z0-9_+\/.=~-]{1,2048}\z/D',$next) && !isset($cursors[$next]),502);
            $cursors[$next]=true; $query['page']=$next;
        }
        // The current month may lag behind UTC. Only a contiguous prefix of
        // whole days can be provisional. Never fill absent days with zero.
        $requestedEnd=$end;
        if (!$complete && $buckets && max($buckets)<$end) {
            $end=max($buckets);
        }
        $expected=(int)ceil(($end-$start)/86400);
        // Verified empty scoped response is distinct from an incomplete nonempty daily sequence.
        abort_unless(!$buckets || count($buckets)===$expected,502);
        ksort($rows); ksort($buckets);
        $snapshot=['source'=>'openai.organization.costs','month'=>$month,'project_id'=>$project->project_id,'currency'=>'USD',
            'start_time'=>$start,'end_time'=>$end,'requested_end_time'=>$requestedEnd,'complete_month'=>$complete,'provider_project_verified'=>true,
            'group_by'=>['project_id','line_item'],'bucket_width'=>'1d',
            'bucket_coverage'=>$buckets,'provider_empty'=>$buckets===[],'line_items'=>array_values($rows),'total_usd'=>$total,
            'rounding'=>'aggregate USD rounded once to micro-USD, half away from zero','response_hashes'=>$hashes,
            'instance_origin'=>rtrim((string)config('app.url'),'/'),'connection_revision'=>$credentials['revision'],
            'tenant_configuration_revision'=>(int)$project->revision,'mode'=>$project->mode,
            'shared_project_allocation_required'=>true,'automatic_environment_allocation'=>false];
        $fingerprint=hash('sha256',json_encode([$month,$project->project_id,$start,$end,$snapshot['instance_origin'],$project->mode,array_values($rows),$buckets],JSON_THROW_ON_ERROR));
        return $this->db()->transaction(function () use ($actor,$tenant,$project,$credentials,$month,$total,$credits,$snapshot,$fingerprint): object {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail(); $this->authorize($actor,true); $this->revalidate($actor,$credentials);
            $current=$this->project($tenant); abort_unless($current->project_id===$project->project_id && (int)$current->revision===(int)$project->revision && $current->mode===$project->mode,409);
            $old=$this->db()->table(self::STATEMENTS)->where('tenant_id',$tenant->id)->where('month',$month)->orderByDesc('id')->first();
            if ($old && hash_equals($old->fingerprint,$fingerprint)) return $old;
            $id=$this->db()->table(self::STATEMENTS)->insertGetId(['tenant_id'=>$tenant->id,'month'=>$month,'project_id'=>$project->project_id,
                'currency'=>'USD','total_usd'=>$total,'total_microusd'=>$this->micro($total),'has_credits'=>$credits,'fingerprint'=>$fingerprint,
                'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'actor_id'=>$actor->id,'created_at'=>now()]);
            return $this->db()->table(self::STATEMENTS)->where('id',$id)->first();
        });
    }
    public function allocation(Account $actor,int $tenantId,string $month,int $statementId,int $usage,int $storage,string $reason): array
    {
        $this->authorize($actor); abort_unless($this->ready() && mb_strlen(trim($reason))>=10 && mb_strlen($reason)<=500,422);
        $row=$this->db()->table(self::STATEMENTS)->where('tenant_id',$tenantId)->where('month',$month)->where('id',$statementId)->first();
        abort_unless($row && $row->currency==='USD' && (int)$row->total_microusd>=0 && $usage>=0 && $storage>=0 && $usage+$storage<=(int)$row->total_microusd,409);
        $snapshot=is_array($row->snapshot)?$row->snapshot:json_decode($row->snapshot,true,64,JSON_THROW_ON_ERROR);
        abort_unless(($snapshot['complete_month']??false)===true && ($snapshot['mode']??null)==='clubunio'
            && ($snapshot['instance_origin']??null)===rtrim((string)config('app.url'),'/'),409);
        $latest=$this->db()->table(self::STATEMENTS)->where('tenant_id',$tenantId)->where('month',$month)->where('project_id',$row->project_id)->orderByDesc('id')->first();
        abort_unless($latest && hash_equals($latest->fingerprint,$row->fingerprint),409);
        return ['id'=>(int)$row->id,'fingerprint'=>$row->fingerprint,'project_id'=>$row->project_id,'total_microusd'=>(int)$row->total_microusd,
            'total_usd'=>$row->total_usd,'allocation_reason'=>$reason,'allocated_usage_microusd'=>$usage,'allocated_storage_microusd'=>$storage,
            'unallocated_microusd'=>(int)$row->total_microusd-$usage-$storage,'has_credits'=>(bool)$row->has_credits,'includes_all_provider_line_items'=>true];
    }

    /** Existing application scheduler only; disabled/missing credentials never make a request. */
    public function sync(): array
    {
        $result=['status'=>'unconfigured','fetched'=>0,'failed'=>0];
        if (!$this->ready()) return $result;
        $connection=$this->db()->table(self::CONNECTION)->where('id',1)->first();
        if (!$connection || !$connection->enabled || !$connection->encrypted_key) return $result;
        $actor=Account::withoutGlobalScopes()->whereKey($connection->actor_id)->where('active',true)->where('api_only',false)->first();
        if (!$actor) return $result;
        try { $this->authorize($actor); } catch (\Throwable) { return $result; }
        $months=[CarbonImmutable::now('UTC')->format('Y-m'),CarbonImmutable::now('UTC')->subMonthNoOverflow()->format('Y-m')];
        $result['status']='completed';
        Tenant::withoutGlobalScopes()->whereIn('id',$this->db()->table('clubora.tenant_ai_connections')->whereNotNull('project_id')->select('tenant_id'))
            ->orderBy('id')->chunkById(50,function ($tenants) use ($actor,$months,&$result): void {
                foreach ($tenants as $tenant) foreach ($months as $month) {
                    try { $this->fetch($actor,$tenant,$month); $result['fetched']++; }
                    catch (\Throwable) { $result['failed']++; $result['status']='attention'; }
                }
            });
        return $result;
    }
}
