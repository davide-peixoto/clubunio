<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Services\{MaterialInventoryAccess, MemberAccessService, ParentAccessPolicy};
use Illuminate\Support\Facades\{Date, DB};
use Tests\TestCase;

class MaterialInventoryStageCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio'); $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants(id INTEGER PRIMARY KEY,name TEXT)',
            'accounts(id INTEGER PRIMARY KEY,active INTEGER,api_only INTEGER)',
            'tenant_accounts(tenant_id INTEGER,account_id INTEGER,role TEXT)',
            'members(id INTEGER PRIMARY KEY,tenant_id INTEGER,birth_date TEXT,archived_at TEXT)',
            'account_member_links(id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,member_id INTEGER,kind TEXT,state TEXT,source TEXT)',
        ] as $sql) $db->statement('CREATE TABLE clubora.'.$sql);
        $db->table('clubora.tenants')->insert(['id'=>71,'name'=>'Synthetic']);
        $db->table('clubora.accounts')->insert(['id'=>1,'active'=>true,'api_only'=>false]);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id'=>71,'account_id'=>1,'role'=>'trainer']);
        foreach ([1=>'1990-01-01',2=>'2013-01-01',3=>'2000-01-01',4=>'2014-01-01',5=>null,
            6=>'2027-01-01',7=>'2008-12-01',8=>'2008-12-02',9=>'2008-02-29',10=>'2012-01-01'] as $id=>$birth) {
            $db->table('clubora.members')->insert(['id'=>$id,'tenant_id'=>71,'birth_date'=>$birth]);
            $db->table('clubora.account_member_links')->insert(['id'=>$id,'tenant_id'=>71,'account_id'=>1,'member_id'=>$id,
                'kind'=>$id===1?'self':'parent','state'=>'approved','source'=>$id===4?'canonical_representative_login':'manual']);
        }
        Date::setTestNow('2026-12-01 12:00:00 Europe/Zurich');
    }

    protected function tearDown(): void { Date::setTestNow(); parent::tearDown(); }

    private function legacy(): object
    {
        $service = new class {
            public array $calls=[];
            public function represented(Account $actor,Tenant $tenant,bool $ownOnly=false)
            {
                $this->calls[]=func_get_args();
                // Deliberately broad fixture policy with one extra installed-policy restriction.
                return Member::withoutGlobalScopes()->where('tenant_id',$tenant->id)->where('id','<>',10);
            }
        };
        $this->instance(MemberAccessService::class,$service);
        $this->instance(ParentAccessPolicy::class,new class {
            public function scope($query,string $link,string $member):void {}
        });
        return $service;
    }

    public function test_old_stage_abi_intersects_approved_self_and_minor_parent_links_only(): void
    {
        $service=$this->legacy(); $access=app(MaterialInventoryAccess::class);
        $actor=Account::findOrFail(1); $tenant=Tenant::findOrFail(71);
        $this->assertSame([1,2,8],$access->representedDocuments($actor,$tenant)->orderBy('id')->pluck('id')->all());
        $this->assertSame([1,2,8],$access->documentSigners($actor,$tenant)->orderBy('id')->pluck('id')->all());
        $this->assertSame([1],$access->representedDocuments($actor,$tenant,true)->orderBy('id')->pluck('id')->all());
        foreach($service->calls as $args) $this->assertCount(3,$args);
        DB::connection('clubunio')->table('clubora.account_member_links')->where('id',2)->update(['state'=>'pending']);
        DB::connection('clubunio')->table('clubora.account_member_links')->where('id',8)->update(['tenant_id'=>72]);
        $this->assertSame([1],$access->documentSigners($actor,$tenant)->orderBy('id')->pluck('id')->all());
        DB::connection('clubunio')->table('clubora.accounts')->where('id',1)->update(['active'=>false]);
        $this->assertFalse($access->documentSigners($actor,$tenant)->exists());
    }

    public function test_old_stage_abi_missing_source_column_fails_closed_for_parent_links(): void
    {
        $this->legacy();
        DB::connection('clubunio')->statement('ALTER TABLE clubora.account_member_links DROP COLUMN source');
        $this->assertSame([1],app(MaterialInventoryAccess::class)->documentSigners(Account::findOrFail(1),Tenant::findOrFail(71))->pluck('id')->all());
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role'=>'profile']);
        $this->assertFalse(app(MaterialInventoryAccess::class)->documentSigners(Account::findOrFail(1),Tenant::findOrFail(71))->exists());
    }

    public function test_old_stage_leap_day_adulthood_matches_postgresql_and_staff_role_adds_no_signers(): void
    {
        $this->legacy(); $access=app(MaterialInventoryAccess::class);
        Date::setTestNow('2026-02-27 12:00:00 Europe/Zurich');
        $this->assertTrue($access->documentSigners(Account::findOrFail(1),Tenant::findOrFail(71))->whereKey(9)->exists());
        Date::setTestNow('2026-02-28 12:00:00 Europe/Zurich');
        $this->assertFalse($access->documentSigners(Account::findOrFail(1),Tenant::findOrFail(71))->whereKey(9)->exists());
        DB::connection('clubunio')->table('clubora.account_member_links')->delete();
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role'=>'office']);
        $this->assertFalse($access->documentSigners(Account::findOrFail(1),Tenant::findOrFail(71))->exists());
    }

    public function test_modern_policy_is_delegated_without_replacing_canonical_rights(): void
    {
        $service=new class {
            public array $calls=[];
            public function represented(Account $actor,Tenant $tenant,bool $ownOnly=false,string $right='legacy')
            {
                $this->calls[]=[$ownOnly,$right];
                return Member::withoutGlobalScopes()->where('tenant_id',$tenant->id)->whereKey(4);
            }
            public function documentSigners(Account $actor,Tenant $tenant)
            {
                $this->calls[]='documentSigners';
                return Member::withoutGlobalScopes()->where('tenant_id',$tenant->id)->whereKey(3);
            }
        };
        $this->instance(MemberAccessService::class,$service);
        $this->instance(ParentAccessPolicy::class,new class {
            public function scope($query,string $link,string $member,string $right='legacy'):void {}
            public function scopeDocumentSigning($query,string $link,string $member):void {}
        });
        $access=app(MaterialInventoryAccess::class); $actor=Account::findOrFail(1); $tenant=Tenant::findOrFail(71);
        $this->assertSame([4],$access->representedDocuments($actor,$tenant)->pluck('id')->all());
        $this->assertSame([3],$access->documentSigners($actor,$tenant)->pluck('id')->all());
        $this->assertSame([[false,'documents'],'documentSigners'],$service->calls);
    }
}
