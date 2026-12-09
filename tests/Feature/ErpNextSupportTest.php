<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{ErpNextSupport,OwnerErpNextCustomers};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class ErpNextSupportTest extends TestCase
{
    private const ID='119d4e80-9c70-484d-b1fb-1b6a41ad4e14';
    private const CLUB='58c31320-51fe-4555-b2a0-054e580da003';
    private array $remote=[];
    private ?string $timeout=null;
    private bool $injectPrivate=false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-owner-erpnext'=>['enabled'=>true,'origin'=>'https://erp.example.test','namespace'=>'test',
                'api_key'=>'test_api_key','api_secret'=>'test_api_secret','platform_origin'=>'https://app.example.test',
                'customer_group'=>'Commercial','territory'=>'Switzerland','timezone'=>'Europe/Zurich']]);
        DB::purge('clubunio');$db=DB::connection('clubunio');$db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,display_name text,active boolean,api_only boolean,preferred_locale text);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_admins(account_id integer,active boolean);
CREATE TABLE clubora.platform_changes(actor_id integer,tenant_id integer,action text,details text);
CREATE TABLE clubora.platform_erpnext_customers(tenant_id integer PRIMARY KEY,origin text,reference text,customer_id text,status text DEFAULT 'pending',actor_id integer,updated_at text,UNIQUE(origin,customer_id));
CREATE TABLE clubora.support_tickets(id text PRIMARY KEY,tenant_id integer,requester_id integer DEFAULT 1,audience text,source_id text,subject text,status text);
CREATE TABLE clubora.tenant_accounts(account_id integer,tenant_id integer,role text);
CREATE TABLE clubora.notifications(id integer PRIMARY KEY,tenant_id integer,account_id integer,title text,body text,object_type text,object_id integer);
CREATE TABLE clubora.support_posts(id integer PRIMARY KEY,ticket_id text,body text,internal boolean,created_at text);
CREATE TABLE clubora.support_attachments(id text,post_id integer,filename text);
CREATE TABLE clubora.support_erpnext_links(ticket_id text PRIMARY KEY,tenant_id integer,origin text,reference text,customer_id text,issue_id text,status text DEFAULT 'pending',last_post_id integer DEFAULT 0,lease_id text,busy_until text,last_sync_at text,last_attempt_at text,updated_at text,UNIQUE(origin,issue_id));
CREATE TABLE clubora.support_erpnext_replies(id integer PRIMARY KEY,ticket_id text,origin text,remote_id text,body text,remote_author text,created_at text,UNIQUE(origin,remote_id));
INSERT INTO clubora.accounts VALUES(1,'Owner',1,0,'de'),(2,'Other',1,0,'en');
INSERT INTO clubora.tenant_accounts VALUES(1,1,'office');
INSERT INTO clubora.tenants VALUES(1,'Synthetic club'),(2,'Other club');
INSERT INTO clubora.platform_admins VALUES(1,1);
SQL);
        $db->table('clubora.support_tickets')->insert([
            ['id'=>self::ID,'tenant_id'=>1,'audience'=>'platform','source_id'=>self::CLUB,'subject'=>'Approved summary','status'=>'open'],
            ['id'=>self::CLUB,'tenant_id'=>1,'audience'=>'club','source_id'=>null,'subject'=>'Private original','status'=>'open']]);
        $db->table('clubora.support_posts')->insert([
            ['id'=>1,'ticket_id'=>self::CLUB,'body'=>'Private club data','internal'=>false],
            ['id'=>2,'ticket_id'=>self::ID,'body'=>'Internal owner note','internal'=>true],
            ['id'=>3,'ticket_id'=>self::ID,'body'=>'Approved <summary>','internal'=>false]]);
        Http::preventStrayRequests();
        Http::fake(function($request) {
            $this->assertTrue($request->hasHeader('Authorization','token test_api_key:test_api_secret'));
            $url=parse_url($request->url());$type=rawurldecode(explode('/',trim($url['path'],'/'))[2]);
            $parts=explode('/',trim($url['path'],'/'));$id=isset($parts[3])?rawurldecode($parts[3]):null;
            $this->assertContains($type,['Customer','Issue','Comment','ClubUnio Support Reply']);
            if($request->method()==='POST') {
                $id=$type.'-'.(count($this->remote[$type]??[])+1);$row=['name'=>$id]+$request->data();
                $this->remote[$type][$id]=$row;
                if($this->timeout===$type){$this->timeout=null;throw new ConnectionException('Synthetic timeout after write');}
                return Http::response(['data'=>$row],200);
            }
            if($id!==null)return isset($this->remote[$type][$id])?Http::response(['data'=>$this->remote[$type][$id]],200):Http::response([],404);
            parse_str($url['query']??'',$query);$filters=json_decode($query['filters']??'[]',true);
            $rows=array_values(array_filter($this->remote[$type]??[],function($row)use($filters){foreach($filters as [$key,$op,$value])if(($row[$key]??null)!=$value)return false;return true;}));
            if($type==='ClubUnio Support Reply'&&$this->injectPrivate)$rows[]=['name'=>'private','issue'=>'Issue-1','docstatus'=>0,'visible_to_club'=>0,'body'=>'Secret draft'];
            return Http::response(['data'=>array_slice($rows,(int)($query['limit_start']??0),100)],200);
        });
    }

    private function owner(): Account {return Account::findOrFail(1);}
    private function customer(): void {app(OwnerErpNextCustomers::class)->ensure($this->owner(),1,'Explicit owner reconciliation');}

    public function test_owner_customer_workspace_renders_without_external_reads_or_secret_values(): void
    {
        config(['clubunio-security.enabled'=>false]);
        $this->actingAs($this->owner(),'clubunio')->get('/platform/erpnext')->assertOk()
            ->assertSee('Synthetic club')->assertSee('clubunio:owner:test:tenant:1')->assertDontSee('test_api_secret')->assertDontSee('test_api_key');
        Http::assertNothingSent();
        $this->actingAs(Account::findOrFail(2),'clubunio')->get('/platform/erpnext')->assertForbidden();
    }

    public function test_customer_write_timeout_recovers_without_duplicate_or_overwriting_existing_data(): void
    {
        $this->timeout='Customer';
        try{$this->customer();$this->fail('Expected transport error');}catch(\RuntimeException){}
        $this->customer();$this->remote['Customer']['Customer-1']['customer_name']='Edited in ERPNext';$this->customer();
        $this->assertCount(1,$this->remote['Customer']);
        $this->assertSame('Edited in ERPNext',$this->remote['Customer']['Customer-1']['customer_name']);
        $this->assertSame('linked',app(OwnerErpNextCustomers::class)->row(1)->status);
        unset($this->remote['Customer']['Customer-1']);
        try{$this->customer();$this->fail('Missing linked customer must not be recreated');}catch(\RuntimeException){}
        $this->assertCount(0,$this->remote['Customer']);
    }

    public function test_support_is_idempotent_and_never_exports_club_history_or_internal_notes(): void
    {
        $this->customer();$service=app(ErpNextSupport::class);
        $this->assertTrue($service->sync($this->owner(),self::ID));$this->assertTrue($service->sync($this->owner(),self::ID));
        $this->assertCount(1,$this->remote['Issue']);$this->assertCount(1,$this->remote['Comment']);
        $this->assertSame('Approved &lt;summary&gt;',$this->remote['Comment']['Comment-1']['content']);
        $all=json_encode($this->remote);$this->assertStringNotContainsString('Private club data',$all);$this->assertStringNotContainsString('Internal owner note',$all);
        $this->denies(404,fn()=>$service->sync($this->owner(),self::CLUB));
    }

    public function test_issue_and_comment_timeouts_reconcile_the_exact_reference_before_retry(): void
    {
        $this->customer();$service=app(ErpNextSupport::class);$this->timeout='Issue';
        $this->assertFalse($service->sync($this->owner(),self::ID));$this->timeout='Comment';
        $this->assertFalse($service->sync($this->owner(),self::ID));$this->assertTrue($service->sync($this->owner(),self::ID));
        $this->assertCount(1,$this->remote['Issue']);$this->assertCount(1,$this->remote['Comment']);
    }

    public function test_only_published_visible_replies_are_imported_once_and_remain_available_offline(): void
    {
        $this->customer();$service=app(ErpNextSupport::class);$service->sync($this->owner(),self::ID);
        $this->remote['ClubUnio Support Reply']=[
            'public'=>['name'=>'public','issue'=>'Issue-1','docstatus'=>1,'visible_to_club'=>1,'body'=>'Public answer <plain>','owner'=>'agent@example.invalid','creation'=>'2026-12-04 10:00:00','modified'=>'2026-12-04 11:00:00'],
            'draft'=>['name'=>'draft','issue'=>'Issue-1','docstatus'=>0,'visible_to_club'=>1,'body'=>'Draft'],
            'internal'=>['name'=>'internal','issue'=>'Issue-1','docstatus'=>1,'visible_to_club'=>0,'body'=>'Internal'],
        ];
        $this->remote['Issue']['Issue-1']['status']='Resolved';
        $this->assertTrue($service->sync($this->owner(),self::ID));$this->assertTrue($service->sync($this->owner(),self::ID));
        $this->assertCount(1,$service->replies(self::ID));$this->assertSame('Public answer <plain>',$service->replies(self::ID)->first()->body);
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.notifications')->count());
        $this->assertSame('closed',DB::connection('clubunio')->table('clubora.support_tickets')->where('id',self::ID)->value('status'));
        $this->assertSame('open',DB::connection('clubunio')->table('clubora.support_tickets')->where('id',self::CLUB)->value('status'));
        config(['clubunio-owner-erpnext.enabled'=>false]);$this->assertCount(1,$service->replies(self::ID));
    }

    public function test_wrong_tenant_or_private_response_is_quarantined_without_import(): void
    {
        $this->customer();$service=app(ErpNextSupport::class);$service->sync($this->owner(),self::ID);
        $this->injectPrivate=true;$this->assertFalse($service->sync($this->owner(),self::ID));$this->assertCount(0,$service->replies(self::ID));
        $this->injectPrivate=false;$this->remote['Issue']['Issue-1']['customer']='Customer-other';
        $this->assertFalse($service->sync($this->owner(),self::ID));
        $this->assertSame('attention',DB::connection('clubunio')->table('clubora.support_erpnext_links')->value('status'));
    }

    public function test_non_owner_and_changed_namespace_cannot_make_external_calls(): void
    {
        $this->denies(403,fn()=>app(OwnerErpNextCustomers::class)->ensure(Account::findOrFail(2),1,'Not an owner action'));
        Http::assertNothingSent();$this->customer();
        config(['clubunio-owner-erpnext.namespace'=>'different']);
        $this->denies(409,fn()=>app(ErpNextSupport::class)->sync($this->owner(),self::ID));
        $this->assertEmpty($this->remote['Issue']??[]);
    }

    private function denies(int $code,callable $action): void
    {
        try{$action();$this->fail('Expected rejection');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame($code,$e->getStatusCode());}
    }
}
