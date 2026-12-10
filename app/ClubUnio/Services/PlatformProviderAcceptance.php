<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{Crypt, DB};

class PlatformProviderAcceptance
{
    public function table() { return DB::connection('clubunio')->table('clubora.platform_provider_checks'); }

    public function configuration(Tenant $tenant, string $kind): array
    {
        if ($kind === 'smtp') {
            $row = app(PlatformTenantSmtp::class)->ready() ? DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->where('tenant_id', $tenant->id)->first() : null;
            return ['configured' => $row !== null, 'revision' => (string) ($row->revision ?? 0), 'fingerprint' => $row ? hash('sha256', $row->encrypted_config) : ''];
        }
        if ($kind === 'openai') {
            if (! config('clubunio-tenant-ai.enabled')) return ['configured' => false, 'revision' => '0', 'fingerprint' => ''];
            $summary = app(TenantAiConfiguration::class)->summary($tenant);
            return ['configured' => $summary['enabled'] && $summary['privacy_reviewed'] && $summary['key_present'] && $summary['verified'],
                'revision' => (string) $summary['revision'], 'fingerprint' => hash('sha256', json_encode($summary, JSON_THROW_ON_ERROR))];
        }
        $plans = app(PlatformDomainProvisioning::class)->table()->where('tenant_id', $tenant->id)->orderBy('id')->get(['id','revision','state']);
        $domains = DB::connection('clubunio')->table('clubora.tenant_domains')->where('tenant_id',$tenant->id)->where('active',true)->orderBy('host')->get(['host','ownership_verified','dns_verified','tls_verified']);
        return ['configured' => $plans->isNotEmpty() || $domains->isNotEmpty(), 'revision' => hash('sha256', json_encode([$plans,$domains], JSON_THROW_ON_ERROR)), 'fingerprint' => app(PlatformDomainProvisioning::class)->configurationHash()];
    }

    public function summary(Tenant $tenant): array
    {
        $result = [];
        foreach (['smtp','openai','domain'] as $kind) {
            $configuration = $this->configuration($tenant, $kind);
            $row = $this->table()->where('tenant_id', $tenant->id)->where('kind', $kind)->first();
            $current = $row && $row->configuration_revision === $configuration['revision'] && $row->valid_until && now()->lt($row->valid_until);
            $metadata = $row ? json_decode($row->metadata, true, flags: JSON_THROW_ON_ERROR) : [];
            $current = $current && ($metadata['source_fingerprint'] ?? '') === $configuration['fingerprint'];
            $result[$kind] = ['configured' => $configuration['configured'], 'configuration_revision' => $configuration['revision'],
                'state' => ! $configuration['configured'] ? 'unconfigured' : ($current ? $row->state : 'pending'),
                'code' => $current ? $row->code : ($configuration['configured'] ? 'check_required' : 'unconfigured'),
                'checked_at' => $row?->checked_at, 'valid_until' => $row?->valid_until, 'revision' => (int) ($row->revision ?? 0),
                'evidence'=>$current ? array_intersect_key($metadata,array_flip(['tls_verified','auth_verified','message_submitted','latency_ms','synthetic_headers_only','dns_tls_verified','binding_not_tested','domains_tested','domains'])) : []];
        }
        return $result;
    }

    public function run(Account $actor, Tenant $tenant, string $kind, string $expectedRevision, bool $confirmed, bool $allowCost = false): array
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless(in_array($kind, ['smtp','openai','domain'], true) && $confirmed, 422, trans('platform_provisioning.confirm_required'));
        abort_unless(config('clubunio-provisioning.probes_enabled'), 409, trans('platform_provisioning.probes_disabled'));
        if ($kind === 'openai') abort_unless($allowCost, 422, trans('platform_provisioning.cost_consent'));
        $configuration = $this->configuration($tenant, $kind);
        abort_unless(hash_equals($configuration['revision'], $expectedRevision), 409, trans('platform_provisioning.stale'));
        $revision = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $kind, $configuration) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $old = $this->table()->where('tenant_id', $tenant->id)->where('kind', $kind)->first();
            abort_if($old && $old->state === 'pending' && $old->code === 'running' && $old->valid_until && now()->lt($old->valid_until), 409, trans('platform_provisioning.running'));
            $revision = (int) ($old->revision ?? 0) + 1;
            $this->table()->updateOrInsert(['tenant_id' => $tenant->id, 'kind' => $kind], ['revision' => $revision,
                'configuration_revision' => $configuration['revision'], 'state' => $configuration['configured'] ? 'pending' : 'unconfigured',
                'code' => $configuration['configured'] ? 'running' : 'unconfigured', 'metadata' => json_encode(['source_fingerprint' => $configuration['fingerprint']]),
                'actor_id' => $actor->id, 'checked_at' => null, 'valid_until' => now()->addMinutes(15), 'updated_at' => now()]);
            return $revision;
        });
        $state = $configuration['configured'] ? 'pass' : 'unconfigured'; $code = 'unconfigured'; $metadata = [];
        if ($configuration['configured']) {
            try {
                if ($kind === 'smtp') {
                    $row = DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->where('tenant_id', $tenant->id)->firstOrFail();
                    $metadata = app(PlatformSmtpConnectionProbe::class)->inspect(json_decode(Crypt::decryptString($row->encrypted_config), true, flags: JSON_THROW_ON_ERROR));
                    $code = 'smtp_authenticated';
                } elseif ($kind === 'openai') {
                    app(TenantAiPolicy::class)->authorize($actor, $tenant, 'import_mapping');
                    $response = app(TenantAiGateway::class)->respond($tenant, 'assistant', ['model' => OpenAiModels::TEXT, 'store' => false, 'max_output_tokens' => 64,
                        'input' => [['role' => 'system', 'content' => 'Return only a JSON object mapping these synthetic column headers to their indexes: first_name, last_name.'],
                            ['role' => 'user', 'content' => '{"headers":["first_name","last_name"],"synthetic":true}']], 'text' => ['format' => ['type' => 'json_object']]]);
                    $text = ''; foreach ($response->json('output', []) as $output) foreach ($output['content'] ?? [] as $content) if (($content['type'] ?? '') === 'output_text') $text .= $content['text'] ?? '';
                    $mapping = json_decode($text, true);
                    if (!is_array($mapping) || count($mapping)!==2 || ($mapping['first_name']??null)!==0 || ($mapping['last_name']??null)!==1) throw new \RuntimeException('check_failed');
                    $metadata = ['synthetic_headers_only' => true]; $code = 'openai_responded';
                } else {
                    $plans = app(PlatformDomainProvisioning::class)->table()->where('tenant_id', $tenant->id)->get();
                    if ($plans->contains(fn ($plan) => app(PlatformDomainProvisioning::class)->accepted($plan))) $code = 'domain_ready';
                    else {
                        $hosts = DB::connection('clubunio')->table('clubora.tenant_domains')->where('tenant_id',$tenant->id)->where('active',true)->limit(5)->pluck('host');
                        if ($hosts->isEmpty()) throw new \RuntimeException('check_required');
                        $domains=[];
                        foreach ($hosts as $host) {
                            app(PlatformDomainProvisioning::class)->host($host);
                            app(PlatformDomainDns::class)->publicAddress($host);
                            $tls=app(PlatformDomainTls::class)->inspect($host);
                            $nameservers=app(PlatformDomainDns::class)->nameservers($host);
                            $domains[]=['host'=>$host,'dns_state'=>'pass','tls_state'=>'pass','tls_valid_until'=>$tls['valid_until']]+$nameservers
                                +['dns_automation'=>$nameservers['dns_provider']==='cloudflare' && app(PlatformCloudflareDns::class)->zone($host,(int)$tenant->id)?'cloudflare_api':'manual_guided'];
                        }
                        $metadata = ['dns_tls_verified'=>true,'binding_not_tested'=>true,'domains_tested'=>$hosts->count(),'domains'=>$domains];
                        $state = 'pending'; $code = 'binding_check_required';
                    }
                }
            } catch (\Throwable) { $state = 'fail'; $code = 'check_failed'; }
        }
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $kind, $configuration, $revision, $state, $code, $metadata) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $current = $this->configuration($tenant, $kind);
            $same = $current === $configuration;
            $this->table()->where('tenant_id', $tenant->id)->where('kind', $kind)->where('revision', $revision)->update([
                'state' => $same ? $state : 'pending', 'code' => $same ? $code : 'configuration_changed',
                'metadata' => json_encode($metadata + ['source_fingerprint' => $configuration['fingerprint']], JSON_THROW_ON_ERROR),
                'checked_at' => $state==='unconfigured'?null:now(), 'valid_until' => now()->addMinutes(15), 'updated_at' => now()]);
            DB::connection('clubunio')->table('clubora.platform_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'action' => 'provider.checked', 'details' => json_encode(['kind' => $kind, 'revision' => $revision, 'state' => $same ? $state : 'pending', 'code' => $same ? $code : 'configuration_changed'])]);
        });
        return $this->summary($tenant)[$kind];
    }
}
