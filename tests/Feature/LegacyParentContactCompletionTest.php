<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\LegacyParentContactCompletion;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class LegacyParentContactCompletionTest extends TestCase
{
    private $db;
    private Tenant $tenant;
    private Account $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[1],
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('clubunio');$this->db=DB::connection('clubunio');$this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,slug text);
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.members(id integer PRIMARY KEY,tenant_id integer,first_name text,last_name text,birth_date text,status_id integer,archived_at text,exit_date text,mother_name text,mother_email text,mother_mobile text,father_name text,father_email text,father_mobile text,billing_recipient_mode text,billing_representative_id integer,billing_recipient_revision integer,notes text);
CREATE TABLE clubora.member_statuses(id integer PRIMARY KEY,tenant_id integer,ends_membership boolean);
CREATE TABLE clubora.representative_relation_types(id integer PRIMARY KEY,tenant_id integer,code text,active boolean);
CREATE TABLE clubora.canonical_contacts(id integer PRIMARY KEY,tenant_id integer,kind text,name text,contact_name text,email text,mobile text,login_email text,revision integer,created_at text,updated_at text);
CREATE TABLE clubora.member_representatives(id integer PRIMARY KEY,tenant_id integer,member_id integer,contact_id integer,relation_type_id integer,state text,is_legal boolean,login_enabled boolean,right_view boolean DEFAULT true,right_schedule boolean DEFAULT true,right_billing boolean DEFAULT true,right_documents boolean DEFAULT true,right_update boolean DEFAULT true,right_future boolean DEFAULT true,valid_from text,valid_until text,revision integer,approved_by integer,approved_at text,created_at text,updated_at text);
CREATE TABLE clubora.representative_billing_migrations(id integer PRIMARY KEY,tenant_id integer,member_id integer,state text,reason text,selected_representative_id integer);
CREATE TABLE clubora.object_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
CREATE TABLE clubora.account_member_links(id integer PRIMARY KEY,tenant_id integer,account_id integer,member_id integer,representative_id integer,state text);
CREATE TABLE clubora.invoices(id integer PRIMARY KEY,tenant_id integer,member_id integer,snapshot text);
SQL);
        $this->db->table('clubora.tenants')->insert([['id'=>1,'name'=>'Fixture','slug'=>'fixture'],['id'=>2,'name'=>'Other','slug'=>'other']]);
        $this->db->table('clubora.accounts')->insert([['id'=>1,'active'=>true,'api_only'=>false],['id'=>2,'active'=>true,'api_only'=>false]]);
        $this->db->table('clubora.tenant_accounts')->insert([['tenant_id'=>1,'account_id'=>1,'role'=>'office'],['tenant_id'=>1,'account_id'=>2,'role'=>'trainer']]);
        $this->db->table('clubora.representative_relation_types')->insert([['id'=>1,'tenant_id'=>1,'code'=>'mother','active'=>true],['id'=>2,'tenant_id'=>1,'code'=>'father','active'=>true]]);
        $base=['tenant_id'=>1,'first_name'=>'Child','last_name'=>'Example','birth_date'=>'2012-03-01','mother_name'=>'Mother Example','mother_email'=>'mother@example.test','mother_mobile'=>null,
            'father_name'=>'Father Example','father_email'=>'father@example.test','father_mobile'=>null,'billing_recipient_mode'=>'representative','billing_representative_id'=>20,'billing_recipient_revision'=>9,'notes'=>'Manual data stays'];
        $this->db->table('clubora.members')->insert(['id'=>1]+$base);
        $this->db->table('clubora.members')->insert(['id'=>2]+array_replace($base,['birth_date'=>'1980-01-01','father_name'=>null,'father_email'=>null,'billing_recipient_mode'=>'self','billing_representative_id'=>null]));
        $this->db->table('clubora.members')->insert(['id'=>3]+array_replace($base,['tenant_id'=>2]));
        $this->db->table('clubora.canonical_contacts')->insert(['id'=>30,'tenant_id'=>1,'kind'=>'person','name'=>'Father Example','email'=>'father@example.test','mobile'=>null,'login_email'=>'father@example.test','revision'=>7]);
        $this->db->table('clubora.member_representatives')->insert(['id'=>20,'tenant_id'=>1,'member_id'=>1,'contact_id'=>30,'relation_type_id'=>2,'state'=>'approved','is_legal'=>true,'login_enabled'=>true,'revision'=>8]);
        $this->db->table('clubora.representative_billing_migrations')->insert([['id'=>40,'tenant_id'=>1,'member_id'=>1,'state'=>'migrated','reason'=>'copy_father','selected_representative_id'=>20],['id'=>41,'tenant_id'=>1,'member_id'=>2,'state'=>'migrated','reason'=>'self','selected_representative_id'=>null]]);
        $this->db->table('clubora.account_member_links')->insert(['id'=>1,'tenant_id'=>1,'account_id'=>2,'member_id'=>1,'representative_id'=>20,'state'=>'approved']);
        $this->db->table('clubora.invoices')->insert(['id'=>1,'tenant_id'=>1,'member_id'=>1,'snapshot'=>'Immutable financial original']);
        $this->tenant=Tenant::findOrFail(1);$this->actor=Account::findOrFail(1);
        Http::preventStrayRequests();Http::fake(fn()=>throw new \LogicException('Unexpected provider request'));Mail::fake();Queue::fake();
    }

    protected function tearDown(): void { DB::purge('clubunio');parent::tearDown(); }
    private function rows(string $table): string { return $this->db->table('clubora.'.$table)->orderBy('id')->get()->toJson(); }

    public function test_apply_preserves_existing_rows_billing_and_links_and_repeats_without_writes(): void
    {
        $service=app(LegacyParentContactCompletion::class);$before=[];
        foreach(['members','representative_billing_migrations','account_member_links','invoices']as$t)$before[$t]=$this->rows($t);
        $contact=(array)$this->db->table('clubora.canonical_contacts')->find(30);$father=(array)$this->db->table('clubora.member_representatives')->find(20);
        $p=$service->preview($this->tenant);self::assertSame(2,$p['counts']['eligible']);$result=$service->apply($this->actor,$this->tenant,$p['plan_hash']);self::assertSame(2,$result['created']);
        foreach($before as$t=>$json)self::assertSame($json,$this->rows($t),$t);
        self::assertSame($contact,(array)$this->db->table('clubora.canonical_contacts')->find(30));self::assertSame($father,(array)$this->db->table('clubora.member_representatives')->find(20));
        foreach($result['rows']as$row){$r=$this->db->table('clubora.member_representatives')->find($row['representative_id']);
            self::assertSame(0,(int)$r->login_enabled);foreach((array)$r as$k=>$v)if(str_starts_with($k,'right_'))self::assertSame(0,(int)$v,$k);
            self::assertSame($r->member_id===1,(bool)$r->is_legal);self::assertNull($this->db->table('clubora.canonical_contacts')->find($row['contact_id'])->login_email);}
        $before=[];foreach(['members','canonical_contacts','member_representatives','object_changes','representative_billing_migrations','account_member_links','invoices']as$t)$before[$t]=$this->rows($t);
        $p=$service->preview($this->tenant);self::assertSame(0,$p['counts']['eligible']);self::assertSame(0,$service->apply($this->actor,$this->tenant,$p['plan_hash'])['created']);
        foreach($before as$t=>$json)self::assertSame($json,$this->rows($t),$t);
        self::assertTrue(Http::recorded()->isEmpty());Mail::assertNothingSent();Queue::assertNothingPushed();
    }

    public function test_stale_plan_and_unauthorized_accounts_cannot_append_contacts(): void
    {
        $service=app(LegacyParentContactCompletion::class);$p=$service->preview($this->tenant);
        $this->db->table('clubora.members')->where('id',1)->update(['mother_email'=>'changed@example.test']);
        $this->rejected(fn()=>$service->apply($this->actor,$this->tenant,$p['plan_hash']),409);
        $this->rejected(fn()=>$service->apply(Account::findOrFail(2),$this->tenant,$service->preview($this->tenant)['plan_hash']),403);
        $this->rejected(fn()=>$service->apply($this->actor,Tenant::findOrFail(2),str_repeat('0',64)),403);
        self::assertSame(1,$this->db->table('clubora.canonical_contacts')->count());self::assertSame(0,$this->db->table('clubora.object_changes')->count());
    }

    public function test_omitted_optional_field_remains_reviewable_until_the_canonical_contact_is_corrected(): void
    {
        $this->db->table('clubora.members')->where('id',1)->update(['mother_email'=>'old-invalid-email']);
        $service=app(LegacyParentContactCompletion::class);$p=$service->preview($this->tenant);self::assertSame(1,$p['counts']['field_review']);
        $result=$service->apply($this->actor,$this->tenant,$p['plan_hash']);self::assertSame(2,$result['created']);
        $row=array_values(array_filter($result['rows'],fn($r)=>$r['member_id']===1))[0];
        self::assertNull($this->db->table('clubora.canonical_contacts')->find($row['contact_id'])->email);
        self::assertSame('old-invalid-email',$this->db->table('clubora.members')->find(1)->mother_email);
        self::assertSame(0,$service->preview($this->tenant)['counts']['eligible']);self::assertSame(1,$service->preview($this->tenant)['counts']['field_review']);
        $this->db->table('clubora.canonical_contacts')->where('id',$row['contact_id'])->update(['email'=>'corrected@example.test']);
        self::assertSame(0,$service->preview($this->tenant)['counts']['field_review']);
    }

    private function rejected(callable $call,int $status): void
    {
        try{$call();self::fail('Expected rejected parent completion');}catch(HttpExceptionInterface$e){self::assertSame($status,$e->getStatusCode());}
    }
}
