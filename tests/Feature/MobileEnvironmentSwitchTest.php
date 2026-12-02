<?php
namespace Tests\Feature;
use App\ClubUnio\Mobile\{MobileEnvironmentSwitch,MobileAccountController};
use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class MobileEnvironmentSwitchTest extends TestCase {
    protected function setUp():void {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-mobile.public_identity.enabled'=>false,'clubunio-mobile.native_keybox_enabled'=>false]);
        DB::purge('clubunio');Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,username text,display_name text,active boolean,api_only boolean,preferred_locale text);
CREATE TABLE clubora.mobile_preferences(account_id integer,language text);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,slug text,name text);
CREATE TABLE clubora.tenant_accounts(account_id integer,tenant_id integer,role text);
INSERT INTO clubora.accounts VALUES (1,'synthetic','Synthetic',1,0,'de');
INSERT INTO clubora.tenants VALUES(1,'one','One'),(2,'two','Two');
INSERT INTO clubora.tenant_accounts VALUES(1,1,'admin'),(1,2,'member');
SQL);
    }
    private function actor():Account{return Account::findOrFail(1);}
    public function test_only_current_admin_and_office_memberships_are_available():void {
        $service=app(MobileEnvironmentSwitch::class);$r=Request::create('http://localhost/profile');
        foreach(['admin','office','trainer','technical_lead','parent','player','member','profile'] as $role){
            DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id',1)->update(['role'=>$role]);
            $this->assertSame(in_array($role,['admin','office'],true)?[1]:[],$service->tenants($r,$this->actor()));
        }
    }
    public function test_bound_club_cannot_borrow_another_clubs_admin_role():void {
        config(['clubunio-domains.hosts'=>['two.example.invalid'=>'two']]);
        $this->assertSame([],app(MobileEnvironmentSwitch::class)->tenants(Request::create('https://two.example.invalid/profile'),$this->actor()));
    }
    public function test_inactive_and_api_accounts_are_closed():void {
        foreach([['active'=>false],['api_only'=>true]] as $changes){
            $a=$this->actor();$a->forceFill($changes);
            $this->assertSame([],app(MobileEnvironmentSwitch::class)->tenants(Request::create('http://localhost/profile'),$a));
        }
    }
    public function test_role_revocation_is_reflected_immediately():void {
        $s=app(MobileEnvironmentSwitch::class);$r=Request::create('http://localhost/profile');
        $this->assertSame([1],$s->tenants($r,$this->actor()));
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id',1)->delete();
        $this->assertSame([],$s->tenants($r,$this->actor()));
    }
    public function test_personal_profile_exposes_only_server_computed_tenant_ids():void {
        $r=Request::create('http://localhost/profile');$r->attributes->set('mobile.actor',$this->actor());
        $response=app(MobileAccountController::class)->profile($r);
        $this->assertSame([1],$response->getData(true)['data']['environment_switch_tenants']);
    }
}
