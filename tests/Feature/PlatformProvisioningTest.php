<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{PlatformDomainDns,PlatformDomainHosting,PlatformDomainProvisioning,PlatformDomainTls,PlatformProviderAcceptance,PlatformSmtpConnectionProbe,TenantAiGateway};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Crypt,DB,Http,Route};
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformProvisioningTest extends TestCase
{
    private array $dns=[];
    private array $cloudflare=[];
    private Account $owner;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url'=>'http://localhost','clubunio-domains.hosts'=>[],'clubunio-domains.central_hosts'=>['localhost'],
            'clubunio-security.enabled'=>false,'clubunio-role-mfa.enabled'=>false,'clubunio-platform-oidc.enabled'=>false,'clubunio-verein-oidc.only'=>false,
            'clubunio-provisioning.probes_enabled'=>true,'clubunio-provisioning.mutations_enabled'=>true,
            'clubunio-provisioning.cname_target'=>'target.example.org','clubunio-provisioning.hosting'=>'unconfigured',
            'clubunio-provisioning.cloudflare.token'=>'synthetic-token','clubunio-provisioning.cloudflare.zones'=>[['suffix'=>'example.org','zone_id'=>str_repeat('a',32),'tenant_ids'=>[10]]],
            'clubunio-tenant-ai.enabled'=>false,'clubunio-support.enabled'=>false,
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('clubunio');$db=DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,username text,display_name text,password text,active boolean,api_only boolean,preferred_locale text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,slug text,platform_revision integer DEFAULT 1,created_at text,updated_at text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.tenant_domains(host text PRIMARY KEY,tenant_id integer,active boolean,ownership_verified boolean,dns_verified boolean,tls_verified boolean,verified_by integer,verified_at text);
CREATE TABLE clubora.platform_domain_plans(id text PRIMARY KEY,tenant_id integer,host text UNIQUE,revision integer DEFAULT 1,state text DEFAULT 'ownership_pending',challenge text,challenge_expires_at text,config_hash text,checks text DEFAULT '{}',resources text DEFAULT '{}',actor_id integer,created_at text DEFAULT CURRENT_TIMESTAMP,updated_at text DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.platform_domain_jobs(id text PRIMARY KEY,tenant_id integer,plan_id text,idempotency_key text,action text,state text,code text,config_hash text,metadata text DEFAULT '{}',actor_id integer,created_at text DEFAULT CURRENT_TIMESTAMP,completed_at text,UNIQUE(tenant_id,idempotency_key));
CREATE TABLE clubora.platform_provider_checks(tenant_id integer,kind text,revision integer,configuration_revision text,state text,code text,metadata text,actor_id integer,checked_at text,valid_until text,updated_at text,PRIMARY KEY(tenant_id,kind));
CREATE TABLE clubora.platform_tenant_smtp(tenant_id integer PRIMARY KEY,revision integer,enabled boolean,encrypted_config text);
INSERT INTO clubora.accounts VALUES(1,'owner@example.test','Owner','unused',1,0,'en'),(2,'ordinary@example.test','Ordinary','unused',1,0,'de');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants(id,name,slug,platform_revision) VALUES(10,'One','one',1),(20,'Two','two',1);
SQL);
        $db->getPdo()->sqliteCreateFunction('hashtextextended',fn($value,$seed)=>1,2);
        $db->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock',fn($value)=>1,1);
        $this->owner=Account::findOrFail(1);$this->tenant=Tenant::findOrFail(10);
        $this->actingAs($this->owner,'clubunio');
        $dns=$this->mock(PlatformDomainDns::class);
        $dns->shouldReceive('records')->andReturnUsing(fn($host,$type)=>$this->dns[$host][$type]??[]);
        $dns->shouldReceive('publicAddress')->andReturn('8.8.8.8');
        $dns->shouldReceive('nameservers')->andReturn(['nameserver_zone'=>'example.org','nameservers'=>['one.ns.cloudflare.com'],'dns_provider'=>'cloudflare']);
        $tls=$this->mock(PlatformDomainTls::class);
        $tls->shouldReceive('inspect')->andReturn(['valid_until'=>now()->addMonth()->toIso8601String(),'peer_fingerprint'=>str_repeat('c',64)]);
        $tls->shouldReceive('bindingProof')->andReturnNull();
        Http::preventStrayRequests();
        if (!Route::has('clubunio.platform.provisioning')) Route::middleware('web')->group(base_path('routes/clubunio-platform-provisioning.php'));
        Route::getRoutes()->refreshNameLookups();
    }

    private function plan(): object
    {
        return app(PlatformDomainProvisioning::class)->create($this->owner,$this->tenant,'club.example.org','Synthetic domain setup');
    }
    private function ownership(object $plan): void {$this->dns['_clubunio-challenge.'.$plan->host]['TXT']=[$plan->challenge];}
    private function target(object $plan): void {$this->dns[$plan->host]['CNAME']=['target.example.org'];}
    private function step(object $plan,string $action,?string $key=null): array
    {
        return app(PlatformDomainProvisioning::class)->step($this->owner,$this->tenant,$plan->id,$action,
            (int)app(PlatformDomainProvisioning::class)->table()->where('id',$plan->id)->value('revision'),$key??(string)Str::uuid(),true,'Synthetic domain action');
    }

    public function test_domains_are_reserved_tenant_bound_and_never_accept_unsafe_hosts(): void
    {
        $plan=$this->plan();
        $this->assertSame('ownership_pending',$plan->state);
        $this->assertSame($plan->id,$this->plan()->id);
        $this->assertSame(1,app(PlatformDomainProvisioning::class)->table()->count());
        foreach (['localhost','127.0.0.1','https://club.example.org','*.example.org','club.example.org:443','Mixed.example.org'] as $host) {
            $this->postJson('/platform/tenants/10/domain-plans',['host'=>$host,'reason'=>'Synthetic unsafe host'])->assertUnprocessable();
        }
        $this->postJson('/platform/tenants/20/domain-plans',['host'=>$plan->host,'reason'=>'Synthetic tenant conflict'])->assertConflict();
        $this->actingAs(Account::findOrFail(2),'clubunio')->getJson('/platform/tenants/10/provisioning')->assertForbidden();
    }

    public function test_actual_checks_are_required_before_atomic_activation_and_expire_honestly(): void
    {
        $plan=$this->plan();
        $this->assertSame('fail',$this->step($plan,'activate')['job']['state']);
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_domains')->count());
        $this->ownership($plan);$this->target($plan);
        $result=$this->step($plan,'verify_tls');
        $this->assertSame('pass',$result['job']['state']);$this->assertTrue($result['state']['domains'][0]['accepted']);
        $this->assertSame('ready',$result['state']['domains'][0]['state']);
        $active=$this->step($plan,'activate');
        $this->assertSame('pass',$active['job']['state']);
        $domain=DB::connection('clubunio')->table('clubora.tenant_domains')->sole();
        $this->assertSame(10,(int)$domain->tenant_id);$this->assertTrue((bool)$domain->active);
        $this->travel(16)->minutes();
        $this->assertFalse(app(PlatformDomainProvisioning::class)->state($this->tenant)['domains'][0]['accepted']);
    }

    public function test_dns_mutation_is_idempotent_and_ambiguous_calls_are_never_repeated(): void
    {
        $plan=$this->plan();$this->ownership($plan);$key=(string)Str::uuid();
        Http::fake(['https://api.cloudflare.com/*'=>function($request){
            if ($request->method()==='GET') return Http::response(['success'=>true,'result'=>$this->cloudflare]);
            $this->cloudflare[]=$request->data()+['id'=>str_repeat('b',32)];
            return Http::response(['success'=>true,'result'=>['id'=>str_repeat('b',32)]]);
        }]);
        $first=$this->step($plan,'provision_dns',$key);$second=$this->step($plan,'provision_dns',$key);
        $this->assertSame('pass',$first['job']['state']);$this->assertSame($first['job']['id'],$second['job']['id']);
        Http::assertSentCount(2);
        $this->assertFalse($first['state']['domains'][0]['accepted']);
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_domains')->count());
        $this->cloudflare=[];
        Http::fake(['https://api.cloudflare.com/*'=>fn($request)=>$request->method()==='GET'?Http::response(['success'=>true,'result'=>[]]):throw new ConnectionException('synthetic timeout')]);
        $uncertain=$this->step($plan,'provision_dns');$this->assertSame('attention',$uncertain['job']['state']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->step($plan,'provision_dns');
    }

    public function test_proof_endpoint_is_empty_host_exact_and_nonce_bound_before_activation(): void
    {
        $plan=$this->plan();$nonce=str_repeat('a',32);
        $response=$this->get('https://club.example.org/.well-known/clubunio-binding/'.$plan->id.'?nonce='.$nonce)->assertNoContent();
        $response->assertHeader('X-ClubUnio-Binding-Proof',app(PlatformDomainProvisioning::class)->proof($plan,$nonce));
        $this->get('https://other.example.org/.well-known/clubunio-binding/'.$plan->id.'?nonce='.$nonce)->assertNotFound();
        $this->get('http://club.example.org/.well-known/clubunio-binding/'.$plan->id.'?nonce='.$nonce)->assertNotFound();
        $this->get('https://club.example.org/.well-known/clubunio-binding/'.$plan->id.'?nonce=bad')->assertNotFound();
        $this->assertNotSame(app(PlatformDomainProvisioning::class)->proof($plan,$nonce),app(PlatformDomainProvisioning::class)->proof($plan,str_repeat('b',32)));
    }

    public function test_unconfigured_smtp_ai_and_existing_dns_tls_are_not_reported_as_full_acceptance(): void
    {
        $providers=app(PlatformProviderAcceptance::class);
        $this->assertSame('unconfigured',$providers->summary($this->tenant)['smtp']['state']);
        $this->assertSame('unconfigured',$providers->run($this->owner,$this->tenant,'smtp','0',true)['state']);
        $this->assertSame('unconfigured',$providers->run($this->owner,$this->tenant,'openai','0',true,true)['state']);
        DB::connection('clubunio')->table('clubora.tenant_domains')->insert(['host'=>'existing.example.org','tenant_id'=>10,'active'=>true,'ownership_verified'=>true,'dns_verified'=>true,'tls_verified'=>true]);
        $configuration=$providers->configuration($this->tenant,'domain');
        $result=$providers->run($this->owner,$this->tenant,'domain',$configuration['revision'],true);
        $this->assertSame('pending',$result['state']);$this->assertSame('binding_check_required',$result['code']);
        $this->assertTrue($result['evidence']['dns_tls_verified']);
        $this->assertSame('cloudflare',$result['evidence']['domains'][0]['dns_provider']);
        Http::assertNothingSent();
    }

    public function test_smtp_check_binds_revision_hides_credentials_and_never_uses_default_mailer(): void
    {
        DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->insert(['tenant_id'=>10,'revision'=>3,'enabled'=>false,
            'encrypted_config'=>Crypt::encryptString(json_encode(['host'=>'smtp.example.org','port'=>587,'username'=>'synthetic@example.test','password'=>'synthetic-private-password']))]);
        $this->mock(PlatformSmtpConnectionProbe::class)->shouldReceive('inspect')->once()->withArgs(fn($configuration)=>$configuration['password']==='synthetic-private-password')
            ->andReturn(['tls_verified'=>true,'auth_verified'=>true,'message_submitted'=>false]);
        $this->postJson('/platform/tenants/10/provider-checks',['kind'=>'smtp','configuration_revision'=>'2','confirmed'=>true])->assertConflict();
        $result=$this->postJson('/platform/tenants/10/provider-checks',['kind'=>'smtp','configuration_revision'=>'3','confirmed'=>true])->assertOk()->assertJsonPath('check.state','pass');
        $this->assertStringNotContainsString('synthetic-private-password',$result->getContent());
        $this->assertStringNotContainsString('synthetic-private-password',json_encode(DB::connection('clubunio')->table('clubora.platform_provider_checks')->get()));
        DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->update(['revision'=>4]);
        $this->assertSame('pending',app(PlatformProviderAcceptance::class)->summary($this->tenant)['smtp']['state']);
        $this->assertSame([],app(PlatformProviderAcceptance::class)->summary($this->tenant)['smtp']['evidence']);
        Http::assertNothingSent();
    }

    public function test_activation_cannot_bypass_disabled_network_or_mutation_policy(): void
    {
        $plan=$this->plan();
        config(['clubunio-provisioning.probes_enabled'=>false]);
        $payload=['action'=>'activate','revision'=>1,'idempotency_key'=>(string)Str::uuid(),'confirmed'=>true,'reason'=>'Synthetic activation policy'];
        $this->postJson('/platform/tenants/10/domain-plans/'.$plan->id.'/steps',$payload)->assertConflict();
        config(['clubunio-provisioning.probes_enabled'=>true,'clubunio-provisioning.mutations_enabled'=>false]);
        $this->postJson('/platform/tenants/10/domain-plans/'.$plan->id.'/steps',$payload)->assertConflict();
        $this->assertSame(0,app(PlatformDomainProvisioning::class)->jobs()->count());
        Http::assertNothingSent();
    }

    public function test_npm_adapter_requires_explicit_dev_endpoint_and_fixed_upstream(): void
    {
        config(['clubunio-provisioning.hosting'=>'npm','clubunio-provisioning.npm.token'=>'synthetic',
            'clubunio-provisioning.npm.endpoint'=>'http://192.168.2.105:81/api',
            'clubunio-provisioning.npm.allowed_endpoints'=>['http://192.168.2.105:81/api'],
            'clubunio-provisioning.npm.allow_private_http'=>true,
            'clubunio-provisioning.npm.upstream_host'=>'192.168.3.157','clubunio-provisioning.npm.upstream_port'=>8092]);
        $hosting=app(PlatformDomainHosting::class);
        $this->assertTrue($hosting->configured());
        config(['clubunio-provisioning.instance'=>'prod']);$this->assertFalse($hosting->configured());
        config(['clubunio-provisioning.instance'=>'dev','clubunio-provisioning.npm.upstream_port'=>22]);$this->assertFalse($hosting->configured());
        config(['clubunio-provisioning.npm.upstream_port'=>8092,'clubunio-provisioning.npm.endpoint'=>'http://169.254.169.254/api']);$this->assertFalse($hosting->configured());
        Http::assertNothingSent();
    }

    public function test_conflicting_dns_record_is_never_overwritten(): void
    {
        $plan=$this->plan();$this->ownership($plan);
        Http::fake(['https://api.cloudflare.com/*'=>Http::response(['success'=>true,'result'=>[
            ['id'=>str_repeat('b',32),'type'=>'A','name'=>'club.example.org','content'=>'8.8.8.8']]])]);
        $result=$this->step($plan,'provision_dns');
        $this->assertSame('dns_conflict',$result['job']['code']);
        $this->assertSame('fail',$result['job']['state']);
        Http::assertSentCount(1);
        Http::assertNotSent(fn($request)=>$request->method()!=='GET');
    }
}
