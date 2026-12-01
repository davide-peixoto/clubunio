<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

class PlatformDomainProvisioning
{
    public const ACTIONS = ['verify_ownership','verify_dns','verify_tls','provision_dns','bind_host','request_certificate','refresh_binding','activate','rollback','reconcile','renew_challenge'];
    private const MUTATIONS = ['provision_dns','bind_host','request_certificate','rollback'];
    private const CODES = ['ownership_pending','dns_pending','tls_unavailable','tls_invalid','binding_pending','binding_conflict','dns_conflict',
        'dns_provider_failed','hosting_provider_failed','provider_uncertain','hosting_unconfigured','certificate_unconfigured','certificate_pending',
        'companion_pending','companion_invalid','rollback_conflict','rollback_requires_operator','dns_unconfigured','configuration_changed'];

    public function table() { return DB::connection('clubunio')->table('clubora.platform_domain_plans'); }
    public function jobs() { return DB::connection('clubunio')->table('clubora.platform_domain_jobs'); }
    public function configurationHash(): string
    {
        $configuration=config('clubunio-provisioning');
        unset($configuration['probes_enabled'],$configuration['mutations_enabled']);
        return hash('sha256',json_encode($configuration,JSON_THROW_ON_ERROR));
    }

    public function host(string $host): string
    {
        Validator::make(['host' => $host], ['host' => ['required','string','max:253','regex:/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*\z/']],
            ['*' => trans('platform_provisioning.invalid_host')])->validate();
        $reserved = [...(array) config('clubunio-domains.central_hosts', []), ...array_keys((array) config('clubunio-domains.hosts', [])), parse_url(config('app.url'), PHP_URL_HOST),
            parse_url(config('clubunio-platform-oidc.origin', ''), PHP_URL_HOST)];
        abort_if(in_array($host, $reserved, true) || preg_match('/\.(?:localhost|local|internal|invalid|test)\z/', $host)
            || filter_var($host, FILTER_VALIDATE_IP), 422, trans('platform_provisioning.invalid_host'));
        return $host;
    }

    public function target(): ?string
    {
        $target = config('clubunio-provisioning.cname_target');
        return is_string($target) && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*\z/', $target) ? $target : null;
    }

    public function create(Account $actor, Tenant $tenant, string $host, string $reason): object
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $host = $this->host($host);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|min:10|max:500'])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $host, $reason) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if (DB::connection('clubunio')->getDriverName() === 'pgsql') DB::connection('clubunio')->select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['clubunio-domain-plan:'.$host]);
            $old = $this->table()->where('host', $host)->first();
            abort_if($old && (int) $old->tenant_id !== (int) $tenant->id, 409, trans('platform_provisioning.host_assigned'));
            abort_if(DB::connection('clubunio')->table('clubora.tenant_domains')->where('host', $host)->where('tenant_id','!=',$tenant->id)->exists(), 409, trans('platform_provisioning.host_assigned'));
            if ($old) return $old;
            $id = (string) Str::uuid();
            $this->table()->insert(['id' => $id, 'tenant_id' => $tenant->id, 'host' => $host, 'actor_id' => $actor->id,
                'challenge' => 'clubunio-'.$tenant->id.'-'.bin2hex(random_bytes(24)),
                'challenge_expires_at' => now()->addHours(168), 'config_hash' => $this->configurationHash()]);
            $this->audit($actor, $tenant, 'domain.plan', ['plan_id' => $id, 'host' => $host, 'reason' => $reason]);
            return $this->table()->where('id', $id)->first();
        });
    }

    public function proof(object $plan, string $nonce): string
    {
        abort_unless((bool)preg_match('/\A[a-f0-9]{32}\z/',$nonce),404);
        return hash_hmac('sha256', implode('|', ['clubunio-binding-v1',$plan->id,$plan->host,config('clubunio-provisioning.instance'),$plan->challenge,$nonce]), (string) config('app.key'));
    }

    public function accepted(object $plan): bool
    {
        if ($plan->config_hash !== $this->configurationHash() || now()->gte($plan->challenge_expires_at)) return false;
        $checks = json_decode($plan->checks, true, flags: JSON_THROW_ON_ERROR);
        foreach (['ownership','dns','tls','binding'] as $kind) {
            if (($checks[$kind]['state'] ?? '') !== 'pass' || empty($checks[$kind]['checked_at'])
                || now()->subMinutes(15)->gt($checks[$kind]['checked_at'])) return false;
        }
        return ! empty($checks['tls']['valid_until']) && now()->lt($checks['tls']['valid_until']);
    }

    public function state(Tenant $tenant): array
    {
        $plans = $this->table()->where('tenant_id', $tenant->id)->orderBy('created_at')->get()->map(function ($plan) use ($tenant) {
            $checks = json_decode($plan->checks, true, flags: JSON_THROW_ON_ERROR);
            foreach ($checks as &$check) if (($check['state'] ?? '') === 'pass' && ($plan->config_hash !== $this->configurationHash() || now()->gte($plan->challenge_expires_at) || empty($check['checked_at']) || now()->subMinutes(15)->gt($check['checked_at']))) $check['state'] = 'pending';
            unset($check);
            return ['id' => $plan->id, 'host' => $plan->host, 'revision' => (int) $plan->revision, 'state' => $plan->state,
                'accepted' => $this->accepted($plan), 'configuration_current' => $plan->config_hash === $this->configurationHash(),
                'challenge' => ['type' => 'TXT', 'name' => '_clubunio-challenge.'.$plan->host, 'value' => $plan->challenge, 'expires_at' => $plan->challenge_expires_at],
                'records' => $this->target() ? [['type' => 'CNAME','name' => $plan->host,'value' => $this->target(),'ttl' => 300]] : [], 'checks' => $checks,
                'resources' => json_decode($plan->resources, true, flags: JSON_THROW_ON_ERROR),
                'jobs' => $this->jobs()->where('tenant_id',$tenant->id)->where('plan_id',$plan->id)->orderByDesc('created_at')->limit(20)->get(['id','action','state','code','created_at','completed_at'])];
        })->all();
        return ['tenant_id' => (int) $tenant->id, 'domains' => $plans,
            'actions' => self::ACTIONS, 'capabilities' => ['probes' => config('clubunio-provisioning.probes_enabled') === true,
                'mutations' => config('clubunio-provisioning.mutations_enabled') === true,
                'hosting_configured' => app(PlatformDomainHosting::class)->configured(), 'dns_target_configured' => $this->target() !== null,
                'hosting' => config('clubunio-provisioning.hosting'), 'instance' => config('clubunio-provisioning.instance')]];
    }

    public function step(Account $actor, Tenant $tenant, string $id, string $action, int $revision, string $key, bool $confirmed, string $reason): array
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless(in_array($action,self::ACTIONS,true) && Str::isUuid($key) && $confirmed,422,trans('platform_provisioning.confirm_required'));
        Validator::make(['reason' => $reason], ['reason' => 'required|string|min:10|max:500'])->validate();
        if (in_array($action,[...self::MUTATIONS,'activate'],true)) abort_unless(config('clubunio-provisioning.mutations_enabled'),409,trans('platform_provisioning.mutations_disabled'));
        if ($action !== 'renew_challenge') abort_unless(config('clubunio-provisioning.probes_enabled'),409,trans('platform_provisioning.probes_disabled'));
        $claimed = false;
        $job = DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$id,$action,$revision,$key,$reason,&$claimed) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $plan = $this->table()->where('tenant_id',$tenant->id)->where('id',$id)->lockForUpdate()->firstOrFail();
            $old = $this->jobs()->where('tenant_id',$tenant->id)->where('idempotency_key',$key)->first();
            if ($old) { abort_unless($old->plan_id === $id && $old->action === $action,409,trans('platform_provisioning.stale')); return $old; }
            abort_unless((int) $plan->revision === $revision,409,trans('platform_provisioning.stale'));
            $this->jobs()->where('plan_id',$id)->where('state','running')->where('created_at','<',now()->subMinutes(5))
                ->update(['state'=>'attention','code'=>'provider_uncertain','completed_at'=>now()]);
            abort_if($this->jobs()->where('plan_id',$id)->where('state','running')->exists(),409,trans('platform_provisioning.running'));
            abort_if(in_array($action,self::MUTATIONS,true) && $action !== 'rollback' && $this->jobs()->where('plan_id',$id)->where('action',$action)->where('state','attention')->exists(),409,trans('platform_provisioning.reconcile_required'));
            $resources = json_decode($plan->resources,true,flags:JSON_THROW_ON_ERROR);
            if ($plan->config_hash !== $this->configurationHash()) {
                abort_unless($action === 'reconcile' && $resources === [],409,trans('platform_provisioning.configuration_changed'));
                $this->table()->where('id',$id)->update(['config_hash'=>$this->configurationHash(),'checks'=>'{}']);
            }
            $jobId = (string) Str::uuid();
            $this->jobs()->insert(['id'=>$jobId,'tenant_id'=>$tenant->id,'plan_id'=>$id,'action'=>$action,'idempotency_key'=>$key,
                'state'=>'running','code'=>'running','config_hash'=>$this->configurationHash(),'actor_id'=>$actor->id]);
            $this->table()->where('id',$id)->update(['revision'=>$revision+1,'updated_at'=>now()]);
            $this->audit($actor,$tenant,'domain.step_started',['plan_id'=>$id,'job_id'=>$jobId,'action'=>$action,'reason'=>$reason]);
            $claimed = true;
            return $this->jobs()->where('id',$jobId)->first();
        });
        // A repeated command is a read of its original result, never another paid/mutating call.
        if (! $claimed || $job->state !== 'running' || (int) $this->table()->where('id',$id)->value('revision') !== $revision+1) return ['job'=>(array)$job,'state'=>$this->state($tenant)];
        $plan = $this->table()->where('id',$id)->where('tenant_id',$tenant->id)->firstOrFail();
        $checks = json_decode($plan->checks,true,flags:JSON_THROW_ON_ERROR); $resources = json_decode($plan->resources,true,flags:JSON_THROW_ON_ERROR);
        $state = 'pass'; $code = 'completed'; $planState = $plan->state;
        try {
            if ($action === 'renew_challenge') {
                $plan->challenge = 'clubunio-'.$tenant->id.'-'.bin2hex(random_bytes(24));
                $plan->challenge_expires_at = now()->addHours(168)->toDateTimeString(); $checks = []; $planState = 'ownership_pending';
            } else {
                if ($action !== 'rollback') $this->ownership($plan,$checks);
                if (in_array($action,['verify_dns','verify_tls','bind_host','request_certificate','refresh_binding','activate'],true)) $this->dns($plan,$checks);
                if ($action === 'verify_tls' || $action === 'activate') {
                    $checks['tls'] = ['state'=>'pass','checked_at'=>now()->toIso8601String()] + app(PlatformDomainTls::class)->inspect($plan->host);
                    app(PlatformDomainTls::class)->bindingProof($plan->host,$plan);
                    $checks['binding'] = ['state'=>'pass','checked_at'=>now()->toIso8601String(),'code'=>'application_proof'];
                } elseif ($action === 'provision_dns') {
                    $zone = app(PlatformCloudflareDns::class)->zone($plan->host,(int)$tenant->id);
                    if (! $zone || ! $this->target() || app(PlatformDomainDns::class)->nameservers($plan->host)['dns_provider']!=='cloudflare') throw new \RuntimeException('dns_unconfigured');
                    $resources = array_replace($resources,app(PlatformCloudflareDns::class)->ensure($zone,$plan->host,$this->target(),$plan->id));
                    $checks['dns'] = ['state'=>'pending','checked_at'=>now()->toIso8601String(),'code'=>'dns_pending'];
                } elseif ($action === 'bind_host') {
                    $created = app(PlatformDomainHosting::class)->bind($plan->host,$plan->id);
                    if (($created['binding_id'] ?? null) === ($resources['binding_id'] ?? null) && ! empty($resources['binding_created'])) $created['binding_created'] = true;
                    $resources = array_replace($resources,$created);
                    $checks['binding'] = ['state'=>'pending','checked_at'=>now()->toIso8601String(),'code'=>'binding_pending'];
                } elseif ($action === 'request_certificate') {
                    $resources = array_replace($resources,app(PlatformDomainHosting::class)->certificate($plan->host,$plan->id,$resources));
                    $checks['tls'] = ['state'=>'pending','checked_at'=>now()->toIso8601String(),'code'=>'certificate_pending'];
                } elseif ($action === 'refresh_binding') {
                    $current = app(PlatformDomainHosting::class)->status($plan->host,$plan->id);
                    $resources = array_replace($resources,$current);
                    app(PlatformDomainTls::class)->bindingProof($plan->host,$plan);
                    $checks['binding'] = ['state'=>'pass','checked_at'=>now()->toIso8601String(),'code'=>'application_proof'];
                } elseif ($action === 'reconcile') {
                    $zone = app(PlatformCloudflareDns::class)->zone($plan->host,(int)$tenant->id);
                    if ($zone && $this->target()) foreach (app(PlatformCloudflareDns::class)->records($zone,$plan->host) as $record) {
                        if (($record['type'] ?? '') === 'CNAME' && ($record['comment'] ?? '') === 'clubunio-plan:'.$plan->id && ($record['content'] ?? '') === $this->target()) {
                            $resources['dns_record_id']=$record['id']; $resources['dns_created']=true;
                        }
                    }
                    if (app(PlatformDomainHosting::class)->configured()) $resources = array_replace($resources,app(PlatformDomainHosting::class)->status($plan->host,$plan->id));
                    // Reconciliation observes resources; uncertainty is not permission to resubmit.
                } elseif ($action === 'rollback') {
                    $this->restoreLocal($actor,$tenant,$plan,$resources,$reason);
                    app(PlatformDomainHosting::class)->rollback($plan->host,$plan->id,$resources);
                    $zone = app(PlatformCloudflareDns::class)->zone($plan->host,(int)$tenant->id);
                    if (! empty($resources['dns_created']) && ! $zone) throw new \RuntimeException('rollback_requires_operator');
                    if ($zone && $this->target()) app(PlatformCloudflareDns::class)->rollback($zone,$plan->host,$this->target(),$plan->id,$resources);
                    $checks=[]; $planState='rolled_back';
                }
                if ($action === 'activate') {
                    $candidate = clone $plan; $candidate->checks=json_encode($checks);
                    if (! $this->accepted($candidate)) throw new \RuntimeException('binding_pending');
                    $planState='active';
                }
            }
        } catch (\Throwable $error) {
            $code = in_array($error->getMessage(),self::CODES,true) ? $error->getMessage() : (in_array($action,self::MUTATIONS,true) ? 'provider_uncertain' : 'check_failed');
            $state = in_array($code,['hosting_unconfigured','dns_unconfigured','certificate_unconfigured'],true) ? 'unconfigured'
                : (in_array($code,['provider_uncertain','companion_pending','binding_pending','certificate_pending','rollback_requires_operator'],true) ? 'attention' : 'fail');
            $planState='attention';
            // Invalidate the evidence for the attempted check, never leave a stale green badge.
            $kind = match($action) { 'verify_ownership'=>'ownership','verify_dns','provision_dns'=>'dns','verify_tls','request_certificate'=>'tls', default=>'binding' };
            $checks[$kind]=['state'=>$state==='unconfigured'?'unconfigured':($state==='attention'?'pending':'fail'),'checked_at'=>now()->toIso8601String(),'code'=>$code];
        }
        if ($state==='pass' && !in_array($planState,['active','rolled_back'],true)) {
            $candidate=clone $plan; $candidate->checks=json_encode($checks);
            $planState=$this->accepted($candidate)?'ready':'ownership_pending';
        }
        DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$plan,$revision,$job,$checks,$resources,$state,$code,$planState,$action,$reason) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $current=$this->table()->where('id',$plan->id)->where('tenant_id',$tenant->id)->lockForUpdate()->firstOrFail();
            $same=(int)$current->revision===$revision+1 && $this->configurationHash()===$job->config_hash;
            if ($same && $state==='pass' && $action==='activate') {
                $candidate=clone $plan; $candidate->checks=json_encode($checks);
                abort_unless($this->accepted($candidate),409,trans('platform_provisioning.stale'));
                $resources=$this->activateLocal($actor,$tenant,$plan,$resources,$reason);
            }
            $this->jobs()->where('id',$job->id)->where('state','running')->update(['state'=>$same?$state:'attention','code'=>$same?$code:'configuration_changed','completed_at'=>now(),
                'metadata'=>json_encode(['resources'=>$resources],JSON_THROW_ON_ERROR)]);
            if ($same) $this->table()->where('id',$plan->id)->update(['state'=>$planState,'checks'=>json_encode($checks,JSON_THROW_ON_ERROR),'resources'=>json_encode($resources,JSON_THROW_ON_ERROR),
                'challenge'=>$plan->challenge,'challenge_expires_at'=>$plan->challenge_expires_at,'updated_at'=>now()]);
            $this->audit($actor,$tenant,'domain.step_finished',['plan_id'=>$plan->id,'job_id'=>$job->id,'state'=>$same?$state:'attention','code'=>$same?$code:'configuration_changed']);
        });
        return ['job'=>(array)$this->jobs()->where('id',$job->id)->first(),'state'=>$this->state($tenant)];
    }

    private function ownership(object $plan,array &$checks): void
    {
        if (now()->gte($plan->challenge_expires_at) || ! in_array($plan->challenge,app(PlatformDomainDns::class)->records('_clubunio-challenge.'.$plan->host,'TXT'),true)) throw new \RuntimeException('ownership_pending');
        $checks['ownership']=['state'=>'pass','checked_at'=>now()->toIso8601String()];
    }

    private function dns(object $plan,array &$checks): void
    {
        if (! $this->target()) throw new \RuntimeException('dns_unconfigured');
        if (! in_array($this->target(),app(PlatformDomainDns::class)->records($plan->host,'CNAME'),true)) throw new \RuntimeException('dns_pending');
        app(PlatformDomainDns::class)->publicAddress($plan->host);
        $checks['dns']=['state'=>'pass','checked_at'=>now()->toIso8601String()];
    }

    private function activateLocal(Account $actor,Tenant $tenant,object $plan,array $resources,string $reason): array
    {
        return DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$plan,$resources,$reason) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $fresh=Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($plan->config_hash===$this->configurationHash(),409);
            $old=DB::connection('clubunio')->table('clubora.tenant_domains')->where('host',$plan->host)->first();
            abort_if($old && (int)$old->tenant_id!==(int)$tenant->id,409);
            $resources['previous_domain'] ??= $old ? array_intersect_key((array)$old,array_flip(['active','ownership_verified','dns_verified','tls_verified'])) : ['active'=>false,'ownership_verified'=>false,'dns_verified'=>false,'tls_verified'=>false];
            app(PlatformAdministrationService::class)->change($actor,$tenant->id,['operation'=>'domain','revision'=>$fresh->platform_revision,'reason'=>$reason,
                'host'=>$plan->host,'active'=>true,'ownership_verified'=>true,'dns_verified'=>true,'tls_verified'=>true]);
            $resources['activated_revision']=(int)$fresh->platform_revision+1;
            return $resources;
        });
    }

    private function restoreLocal(Account $actor,Tenant $tenant,object $plan,array &$resources,string $reason): void
    {
        if (! isset($resources['activated_revision'])) return;
        $fresh=Tenant::findOrFail($tenant->id);
        if ((int)$fresh->platform_revision!==(int)$resources['activated_revision']) throw new \RuntimeException('rollback_conflict');
        app(PlatformAdministrationService::class)->change($actor,$tenant->id,['operation'=>'domain','revision'=>$fresh->platform_revision,'reason'=>$reason,'host'=>$plan->host]+$resources['previous_domain']);
        unset($resources['activated_revision']);
    }

    private function audit(Account $actor,Tenant $tenant,string $action,array $details): void
    {
        DB::connection('clubunio')->table('clubora.platform_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR)]);
    }
}
