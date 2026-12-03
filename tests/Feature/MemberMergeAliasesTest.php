<?php
namespace Tests\Feature;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\{MemberMergeAliases, BexioInvoiceImportService};
use Tests\TestCase;
class MemberMergeAliasesTest extends TestCase
{
    private function binding(): array { return ['tenant_id'=>12,'source_id'=>101,'target_id'=>202,'connection_hash'=>str_repeat('a',64),'contact_id'=>'300','contact_number'=>'101']; }
    public function test_connection_tenant_and_tampering_fail_closed(): void {
        $b=$this->binding();$e=MemberMergeAliases::seal($b);
        $this->assertSame($b['source_id'],MemberMergeAliases::verified($e,12,str_repeat('a',64))['source_id']);
        $this->assertNull(MemberMergeAliases::verified($e,13,str_repeat('a',64)));
        $this->assertNull(MemberMergeAliases::verified($e,12,str_repeat('b',64)));
        $bad=$b;$bad['contact_id']=['invalid'];$this->assertNull(MemberMergeAliases::verified(MemberMergeAliases::seal($bad),12,str_repeat('a',64)));
        $bad=$b;$bad['extra']='invalid';$this->assertNull(MemberMergeAliases::verified(MemberMergeAliases::seal($bad),12,str_repeat('a',64)));
        $e['binding']['target_id']=303;$this->assertNull(MemberMergeAliases::verified($e,12,str_repeat('a',64)));
    }
    public function test_jsonb_key_order_does_not_invalidate_signed_binding(): void {
        $e=MemberMergeAliases::seal($this->binding());$e['binding']=array_reverse($e['binding'],true);
        $this->assertNotNull(MemberMergeAliases::verified($e,12,str_repeat('a',64)));
    }
    public function test_only_exact_alias_pair_can_match_and_collisions_still_stop(): void {
        $m=(new Member)->forceFill(['id'=>202,'legacy_id'=>202,'member_number'=>202,'bexio_contact_id'=>400]);
        $index=['contacts'=>['300'=>[202=>$m]],'numbers'=>['101'=>[202=>$m]],'merge_pairs'=>['300'=>['101'=>[202=>true]]]];
        $method=new \ReflectionMethod(BexioInvoiceImportService::class,'member');$service=app(BexioInvoiceImportService::class);
        $this->assertSame($m,$method->invoke($service,$index,['id'=>300,'nr'=>101])[0]);
        $this->assertSame('contact_identity_conflict',$method->invoke($service,$index,['id'=>300,'nr'=>202])[1]);
        $other=(new Member)->forceFill(['id'=>303]);$index['numbers']['101'][303]=$other;
        $this->assertSame('member_ambiguous',$method->invoke($service,$index,['id'=>300,'nr'=>101])[1]);
    }
}
