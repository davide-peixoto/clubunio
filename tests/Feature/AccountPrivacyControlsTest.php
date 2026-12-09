<?php
namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{AccountDeletionRequests,ChatParentalConsent,MemberAccessService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class AccountPrivacyControlsTest extends TestCase
{
    private $db;
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 12:00','Europe/Zurich'));
        config(['clubunio-support.enabled'=>true,'clubunio-parent-access.enabled'=>true,'clubunio-representatives.enabled'=>false,
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('clubunio'); $this->db=DB::connection('clubunio');
        $this->db->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer primary key,active integer,api_only integer,username text,display_name text,preferred_locale text);
INSERT INTO clubora.accounts VALUES(1,1,0,'child','Child','de'),(2,1,0,'parent','Parent','de'),(3,1,0,'other','Other','en'),(4,1,0,'office','Office','en');
CREATE TABLE clubora.tenants(id integer primary key); INSERT INTO clubora.tenants VALUES(10),(20);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer);
INSERT INTO clubora.tenant_accounts VALUES(10,1,'member',1),(10,2,'member',1),(10,4,'office',1);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,birth_date text,archived_at text,exit_date text,status_id integer,mother_email text,father_email text);
INSERT INTO clubora.members VALUES(7,10,'Demo','Child','2018-02-01',null,null,null,'parent@example.invalid',null);
CREATE TABLE clubora.member_statuses(id integer primary key,tenant_id integer,ends_membership integer);
CREATE TABLE clubora.account_member_links(id integer primary key,tenant_id integer,account_id integer,member_id integer,kind text,state text,source text,revision integer,reviewed_by integer,representative_id integer);
INSERT INTO clubora.account_member_links VALUES(1,10,1,7,'self','approved','office',1,4,null),(2,10,2,7,'parent','approved','backoffice_review',1,4,null);
CREATE TABLE clubora.chat_parental_consents(tenant_id integer,member_id integer,parent_link_id integer,parent_link_revision integer,allowed integer,revision integer,decided_by integer,decided_at text,primary key(tenant_id,member_id));
CREATE TABLE clubora.account_deletion_requests(id text primary key,tenant_id integer,account_id integer,ticket_id text,created_at text,unique(tenant_id,account_id));
CREATE TABLE clubora.support_tickets(id text primary key,tenant_id integer,requester_id integer,audience text,subject text,status text default 'open');
CREATE TABLE clubora.support_posts(id integer primary key autoincrement,ticket_id text,author_id integer,body text,internal integer);
CREATE TABLE clubora.notifications(id integer primary key autoincrement,tenant_id integer,account_id integer,title text,body text,object_type text,object_id integer);
CREATE TABLE clubora.object_changes(id integer primary key autoincrement,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
SQL);
    }
    protected function tearDown(): void { CarbonImmutable::setTestNow(); DB::purge('clubunio'); parent::tearDown(); }
    private function tenant(int $id=10): Tenant { return Tenant::findOrFail($id); }
    private function denied(callable $run,int $status=403): void {
        try { $run(); $this->fail('Expected denial'); } catch(HttpExceptionInterface $e) { $this->assertSame($status,$e->getStatusCode()); } catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e) { $this->assertSame(404,$status); }
    }
    public function test_child_requires_explicit_legal_parent_decision_and_fresh_revision(): void
    {
        $s=app(ChatParentalConsent::class);$child=Account::find(1);$parent=Account::find(2);$tenant=$this->tenant();
        $this->assertTrue($s->needsSafetyNotice($child,$tenant));
        $this->assertFalse($s->needsSafetyNotice($parent,$tenant));
        $this->assertFalse($s->allows($child,$tenant));
        $this->assertSame(false,$s->profile($parent,$tenant)['Children'][0]['Allowed']);
        $s->decide($parent,$tenant,7,0,true,fn()=>null);
        $this->assertTrue($s->allows($child,$tenant));
        $this->denied(fn()=>$s->decide($parent,$tenant,7,0,false,fn()=>null),409);
        $s->decide($parent,$tenant,7,1,false,fn()=>null);
        $this->assertFalse($s->allows($child,$tenant));
        $s->decide($parent,$tenant,7,2,true,fn()=>null);
        $this->db->table('clubora.account_member_links')->where('id',2)->update(['revision'=>2]);
        $this->assertFalse($s->allows($child,$tenant));
        $this->denied(fn()=>$s->decide(Account::find(3),$tenant,7,3,true,fn()=>null));
        $this->denied(fn()=>$s->decide($child,$tenant,7,3,true,fn()=>null));
        $this->denied(fn()=>$s->decide($parent,$this->tenant(20),7,0,true,fn()=>null),404);
    }
    public function test_age_boundary_unknown_age_revoked_parent_and_role_never_bypass(): void
    {
        $s=app(ChatParentalConsent::class);$child=Account::find(1);$parent=Account::find(2);$tenant=$this->tenant();
        $this->db->table('clubora.tenant_accounts')->where('account_id',1)->update(['role'=>'admin']);
        $this->assertFalse($s->allows($child,$tenant));
        $s->decide($parent,$tenant,7,0,true,fn()=>null);
        $this->db->table('clubora.account_member_links')->where('id',2)->update(['state'=>'revoked']);
        $this->assertFalse($s->allows($child,$tenant));
        $this->db->table('clubora.members')->where('id',7)->update(['birth_date'=>null]);
        $this->assertFalse($s->allows($child,$tenant));
        $this->db->table('clubora.members')->where('id',7)->update(['birth_date'=>'2013-12-03']);
        $this->assertTrue($s->allows($child,$tenant));
        $this->db->table('clubora.members')->where('id',7)->update(['birth_date'=>'2013-12-04']);
        $this->assertFalse($s->allows($child,$tenant));
    }
    public function test_deletion_retries_create_one_office_ticket_and_never_change_membership_or_identity(): void
    {
        $access=$this->createMock(MemberAccessService::class);$access->method('canEnter')->willReturn(true);
        $this->app->instance(MemberAccessService::class,$access);
        $this->app->instance('request',\Illuminate\Http\Request::create('http://localhost/privacy','POST'));
        $accounts=$this->db->table('clubora.accounts')->get()->toJson();
        $members=$this->db->table('clubora.members')->get()->toJson();
        $links=$this->db->table('clubora.account_member_links')->get()->toJson();
        $s=app(AccountDeletionRequests::class);$a=Account::find(2);$t=$this->tenant();$auth=0;
        $first=$s->submit($a,$t,function()use(&$auth){$auth++;});
        $this->assertSame($first,$s->submit($a,$t,function()use(&$auth){$auth++;}));
        $this->assertSame(2,$auth);
        $this->assertSame(1,$this->db->table('clubora.support_tickets')->count());
        $this->assertSame(1,$this->db->table('clubora.notifications')->count());
        $this->assertSame('support',$this->db->table('clubora.notifications')->value('object_type'));
        $this->assertNull($s->current(Account::find(3),$t));
        $this->assertNull($s->current($a,$this->tenant(20)));
        $this->assertSame($accounts,$this->db->table('clubora.accounts')->get()->toJson());
        $this->assertSame($members,$this->db->table('clubora.members')->get()->toJson());
        $this->assertSame($links,$this->db->table('clubora.account_member_links')->get()->toJson());
    }
    public function test_parent_email_proof_and_underage_guardian_are_rechecked(): void
    {
        $s=app(ChatParentalConsent::class); $tenant=$this->tenant(); $parent=Account::find(2); $child=Account::find(1);
        $s->decide($parent,$tenant,7,0,true,fn()=>null);
        $this->db->statement('CREATE TABLE clubora.account_parent_email_proofs(account_id integer,email text,verified_at text)');
        $this->db->table('clubora.account_member_links')->where('id',2)->update(['source'=>'verified_parent_login']);
        $this->assertFalse($s->allows($child,$tenant));
        $this->db->table('clubora.account_parent_email_proofs')->insert(['account_id'=>2,'email'=>'parent@example.invalid','verified_at'=>'2026-12-03']);
        $this->assertTrue($s->allows($child,$tenant));
        $this->db->table('clubora.members')->where('id',7)->update(['mother_email'=>'different@example.invalid']);
        $this->assertFalse($s->allows($child,$tenant));
        $this->db->table('clubora.members')->where('id',7)->update(['mother_email'=>'parent@example.invalid']);
        $this->db->table('clubora.members')->insert(['id'=>8,'tenant_id'=>10,'first_name'=>'Young','last_name'=>'Guardian','birth_date'=>'2015-01-01']);
        $this->db->table('clubora.account_member_links')->insert(['id'=>3,'tenant_id'=>10,'account_id'=>2,'member_id'=>8,'kind'=>'self','state'=>'approved','source'=>'office','revision'=>1]);
        $this->assertFalse($s->allows($child,$tenant));
        $this->denied(fn()=>$s->decide($parent,$tenant,7,1,true,fn()=>null));
    }
    public function test_disabled_and_simulated_accounts_cannot_submit_deletion(): void
    {
        $this->app->instance('request',\Illuminate\Http\Request::create('http://localhost/privacy','POST'));
        $s=app(AccountDeletionRequests::class); $actor=Account::find(2); $tenant=$this->tenant();
        $this->db->table('clubora.accounts')->where('id',2)->update(['active'=>0]);
        $this->denied(fn()=>$s->submit($actor,$tenant,fn()=>null));
        $this->db->table('clubora.accounts')->where('id',2)->update(['active'=>1]);
        request()->attributes->set('clubunio_impersonation',(object)['tenant_id'=>10,'target_id'=>2]);
        $this->denied(fn()=>$s->submit($actor,$tenant,fn()=>null));
        $this->assertSame(0,$this->db->table('clubora.support_tickets')->count());
    }
    public function test_public_deletion_information_needs_no_login_and_only_enabled_languages(): void
    {
        $controller=app(\App\ClubUnio\Http\AccountDeletionInformationController::class);
        foreach (['de','en'] as $locale) {
            $response=$controller(request(),$locale);
            $this->assertSame(200,$response->getStatusCode());
            $this->assertStringContainsString('mailto:info@clubunio.com',$response->getContent());
            $this->assertStringNotContainsString('account_privacy.public_',$response->getContent());
            $this->assertStringContainsString('<html lang="'.$locale.'">',$response->getContent());
            $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"',$response->getContent());
        }
        $this->denied(fn()=>$controller(request(),'fr'),404);
    }

    public function test_parent_account_disable_or_api_only_revokes_existing_consent_immediately(): void
    {
        $s=app(ChatParentalConsent::class);$parent=Account::findOrFail(2);$child=Account::findOrFail(1);$tenant=$this->tenant();
        $s->decide($parent,$tenant,7,0,true,fn()=>null);
        foreach ([['active'=>0,'api_only'=>0],['active'=>1,'api_only'=>1]] as $values) {
            $this->db->table('clubora.accounts')->where('id',2)->update($values);
            $this->assertFalse($s->allows($child,$tenant));
            $this->denied(fn()=>$s->decide($parent,$tenant,7,1,true,fn()=>null));
        }
        $this->assertSame(1,(int)$this->db->table('clubora.chat_parental_consents')->value('revision'));
    }

}
