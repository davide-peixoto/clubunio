<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{PlatformOnboarding,PlatformImportWorkbook};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PlatformOnboardingTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>false]]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer PRIMARY KEY, active integer, api_only integer)',
            'tenants (id integer PRIMARY KEY, name text, license_plan text)',
            'platform_admins (account_id integer PRIMARY KEY, active integer)',
            'tenant_accounts (tenant_id integer, account_id integer, role text)',
            'tenant_domains (tenant_id integer, active integer, ownership_verified integer, dns_verified integer, tls_verified integer)',
            'platform_changes (id integer PRIMARY KEY, actor_id integer, tenant_id integer, action text, details text)',
            'platform_onboarding (tenant_id integer PRIMARY KEY, revision integer, checklist text, contact_name text, contact_email text, updated_by integer, updated_at text)',
            'platform_imports (id text PRIMARY KEY, tenant_id integer, actor_id integer, kind text, fingerprint text, status text, payload text, mapping text, result text, created_at text DEFAULT CURRENT_TIMESTAMP, applied_at text, UNIQUE(tenant_id,kind,fingerprint))',
            'teams (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, name text, description text)',
            'member_statuses (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, active integer DEFAULT 1, code text, name text)',
            'member_types (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, active integer DEFAULT 1, code text, name text)',
        ] as $sql) $db->statement('CREATE TABLE clubora.'.$sql);
        $db->table('clubora.accounts')->insert(['id'=>1,'active'=>1,'api_only'=>0]);
        $db->table('clubora.platform_admins')->insert(['account_id'=>1,'active'=>1]);
        $db->table('clubora.tenants')->insert([['id'=>1,'name'=>'One','license_plan'=>'club'],['id'=>2,'name'=>'Two','license_plan'=>null]]);
        $this->actor = Account::findOrFail(1); $this->tenant = Tenant::findOrFail(1);
    }
    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_preview_apply_is_tenant_scoped_atomic_and_idempotent(): void
    {
        $service = app(PlatformOnboarding::class);
        $rows = [['external_id','name','description'],['team-1','Juniors','Synthetic']];
        $id = $service->stage($this->actor,$this->tenant,'teams',$rows,[]);
        $this->assertSame([], $service->preview($this->tenant,$id)['rows'][0]['errors']);
        $this->assertSame($id,$service->stage($this->actor,$this->tenant,'teams',$rows,[]));
        $service->apply($this->actor,$this->tenant,$id); $service->apply($this->actor,$this->tenant,$id);
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.teams')->count());
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.teams')->where('tenant_id',2)->count());
        $this->assertSame('applied',$service->preview($this->tenant,$id)['batch']->status);
        $this->assertSame([],$service->preview($this->tenant,$id)['rows'][0]['errors'],'Applied batch history must not report its own records as new duplicates.');
        try { $service->preview(Tenant::find(2),$id); $this->fail('Cross-tenant preview accepted'); } catch (HttpException $e) { $this->assertSame(404,$e->getStatusCode()); }
    }
    public function test_duplicates_and_revoked_operator_cannot_apply(): void
    {
        $service = app(PlatformOnboarding::class);
        $id = $service->stage($this->actor,$this->tenant,'teams',[['external_id','name'],['t1','One'],['t2','One']],[]);
        $this->assertNotEmpty($service->preview($this->tenant,$id)['rows'][1]['errors']);
        try { $service->apply($this->actor,$this->tenant,$id); $this->fail('Invalid batch applied'); } catch (ValidationException $e) { $this->assertSame(0,DB::connection('clubunio')->table('clubora.teams')->count()); }
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>0]);
        $this->expectException(HttpException::class);
        $service->apply($this->actor,$this->tenant,$id);
    }
    public function test_checklist_resumes_rejects_stale_revision_and_requires_readiness(): void
    {
        $service = app(PlatformOnboarding::class);
        $service->save($this->actor,$this->tenant,['revision'=>0,'contact_name'=>'Synthetic','contact_email'=>'test@example.test','steps'=>['contacts']]);
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.platform_onboarding')->value('revision'));
        try { $service->save($this->actor,$this->tenant,['revision'=>0]); $this->fail('Stale save accepted'); } catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        $this->expectException(ValidationException::class);
        $service->save($this->actor,$this->tenant,['revision'=>1,'steps'=>PlatformOnboarding::STEPS]);
    }
    public function test_workbook_round_trip_preserves_text_and_rejects_formulas(): void
    {
        $workbook = app(PlatformImportWorkbook::class); $path = tempnam(sys_get_temp_dir(),'cu-test-');
        try {
            file_put_contents($path,$workbook->write([['external_id','name'],['001','Müller & Sons'],['002','=SUM(1,2)']]));
            $rows = $workbook->read($path,'xlsx');
            $this->assertSame('001',$rows[1][0]); $this->assertSame('Müller & Sons',$rows[1][1]);
            $this->assertSame('=SUM(1,2)',$rows[2][1]); // Text is preserved; never executed.
            $zip = new \ZipArchive; $zip->open($path); $zip->addFromString('xl/worksheets/sheet1.xml','<worksheet><sheetData><row><c r="A1"><f>1+1</f><v>2</v></c></row></sheetData></worksheet>'); $zip->close();
            $this->expectException(ValidationException::class); $workbook->read($path,'xlsx');
        } finally { unlink($path); }
    }
    public function test_mapping_requires_unique_source_columns(): void
    {
        $this->expectException(ValidationException::class);
        app(PlatformOnboarding::class)->mapping('teams',['source','title'],['external_id'=>0,'name'=>0]);
    }
    public function test_member_apply_uses_canonical_member_service_and_active_support(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.members (id integer PRIMARY KEY, tenant_id integer, email text)');
        $db->statement('CREATE TABLE clubora.billing_recipients (id integer PRIMARY KEY, tenant_id integer, active integer, email_field text)');
        $db->table('clubora.billing_recipients')->insert(['id'=>30,'tenant_id'=>1,'active'=>1,'email_field'=>'email']);
        $db->table('clubora.member_statuses')->insert(['id'=>10,'tenant_id'=>1,'active'=>1,'code'=>'active','name'=>'Active']);
        $db->table('clubora.member_types')->insert(['id'=>20,'tenant_id'=>1,'active'=>1,'code'=>'adult','name'=>'Adult']);
        $support = \Mockery::mock(\App\ClubUnio\Services\OwnerSupport::class);
        $support->shouldReceive('allows')->once()->with($this->actor,$this->tenant)->andReturn(true);
        $this->app->instance(\App\ClubUnio\Services\OwnerSupport::class,$support);
        $member = new \App\ClubUnio\Models\Member; $member->forceFill(['id'=>55]);
        $members = \Mockery::mock(\App\ClubUnio\Services\MemberService::class);
        $members->shouldReceive('create')->once()->with($this->actor,$this->tenant,\Mockery::on(fn($data)=>$data['status_id']==10 && $data['type_id']==20 && !isset($data['external_id'])))->andReturn($member);
        $this->app->instance(\App\ClubUnio\Services\MemberService::class,$members);
        $service = app(PlatformOnboarding::class);
        $id = $service->stage($this->actor,$this->tenant,'members',[
            ['external_id','first_name','last_name','status_id','type_id','billing_recipient_id','email'],['person-1','Synthetic','Member','10','20','30','synthetic@example.test'],
        ],[]);
        $service->apply($this->actor,$this->tenant,$id);
        $this->assertSame('[{"external_id":"person-1","id":55}]',$db->table('clubora.platform_imports')->where('id',$id)->value('result'));
    }
    public function test_ai_route_requires_opt_in_and_only_passes_explicit_headers(): void
    {
        config(['clubunio-platform-oidc.enabled'=>false]);
        $this->withoutMiddleware();
        $mapping = \Mockery::mock(\App\ClubUnio\Services\PlatformImportMapping::class);
        $mapping->shouldReceive('suggest')->once()->with(\Mockery::on(fn($tenant)=>$tenant->id===1),'teams',['Source','Team'],\Mockery::on(fn($actor)=>$actor->id===$this->actor->id))->andReturn(['external_id'=>0,'name'=>1]);
        $this->app->instance(\App\ClubUnio\Services\PlatformImportMapping::class,$mapping);
        $url = route('clubunio.platform.onboarding.suggest',1);
        $this->actingAs($this->actor,'clubunio')->postJson($url,['kind'=>'teams','headers'=>'Source, Team'])->assertUnprocessable();
        $this->actingAs($this->actor,'clubunio')->post($url,['kind'=>'teams','headers'=>'Source, Team','confirmed'=>1,'rows'=>[['sensitive'=>'never send']]])->assertRedirect(route('clubunio.platform.onboarding',1));
        $payload = (new \App\ClubUnio\Services\PlatformImportMapping)->payload('teams',['Source','Team']);
        $this->assertFalse($payload['store']);
        $this->assertArrayNotHasKey('tools',$payload);
        $this->assertSame(['fields'=>PlatformOnboarding::FIELDS['teams'],'headers'=>['Source','Team']],json_decode($payload['input'][1]['content'],true));
    }
    public function test_template_has_localized_examples_without_importable_example_records(): void
    {
        $workbook = new PlatformImportWorkbook;
        $path = tempnam(sys_get_temp_dir(),'cu-prompt-');
        try {
            file_put_contents($path,$workbook->write([['external_id','name']],[['title'=>'Quellreferenz','prompt'=>'Beispiel: source-001'],['title'=>'Name','prompt'=>'Beispiel: Juniors']]));
            $this->assertSame([['external_id','name']],$workbook->read($path,'xlsx'));
            $zip = new \ZipArchive; $zip->open($path); $xml = $zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close();
            $this->assertStringContainsString('dataValidation',$xml); $this->assertStringContainsString('Beispiel: source-001',$xml);
        } finally { unlink($path); }
    }
}
