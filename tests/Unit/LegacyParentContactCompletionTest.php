<?php

namespace Tests\Unit;

use App\ClubUnio\Services\LegacyParentContactCompletion;
use PHPUnit\Framework\TestCase;

class LegacyParentContactCompletionTest extends TestCase
{
    private function fixture(): array
    {
        return ['tenant_id'=>12,'today'=>'2026-12-11','current_ids'=>[1],'history'=>[],
            'members'=>[['id'=>1,'tenant_id'=>12,'birth_date'=>'2012-03-01','mother_name'=>'Mother Example','mother_email'=>'mother@example.test','mother_mobile'=>'+41791234567',
                'father_name'=>'Father Example','father_email'=>'father@example.test','father_mobile'=>'+41797654321','billing_recipient_mode'=>'representative','billing_representative_id'=>20]],
            'representatives'=>[['id'=>20,'tenant_id'=>12,'member_id'=>1,'contact_id'=>30,'relation_type_id'=>2,'state'=>'approved','is_legal'=>true,'valid_from'=>null,'valid_until'=>null]],
            'contacts'=>[['id'=>30,'tenant_id'=>12,'kind'=>'person','name'=>'Father Example','email'=>'father@example.test','mobile'=>'+41797654321']],
            'types'=>[['id'=>1,'tenant_id'=>12,'code'=>'mother','active'=>true],['id'=>2,'tenant_id'=>12,'code'=>'father','active'=>true]],
            'ledgers'=>[['id'=>40,'tenant_id'=>12,'member_id'=>1,'state'=>'migrated','reason'=>'copy_father','selected_representative_id'=>20]]];
    }

    public function test_missing_other_parent_is_additive_and_preserves_every_input_field(): void
    {
        $s=$this->fixture();$before=$s;$p=(new LegacyParentContactCompletion)->plan($s);
        self::assertSame($before,$s);self::assertSame(1,$p['counts']['eligible']);
        self::assertSame(1,$p['counts']['existing_parent_sides_preserved']);
        self::assertSame('mother',$p['candidates'][0]['side']);self::assertTrue($p['candidates'][0]['is_legal']);
        self::assertSame(20,$p['candidates'][0]['anchor_id']);self::assertArrayNotHasKey('billing_recipient_mode',$p['candidates'][0]);
        self::assertArrayNotHasKey('login_email',$p['candidates'][0]['contact']);
    }

    public function test_existing_revoked_pending_or_expired_parent_is_never_recreated(): void
    {
        foreach(['revoked','pending','approved']as$state){$s=$this->fixture();$s['representatives'][]=['id'=>21,'tenant_id'=>12,'member_id'=>1,'contact_id'=>31,'relation_type_id'=>1,'state'=>$state,'valid_until'=>'2020-01-01'];
            $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(0,$p['counts']['eligible'],$state);self::assertSame(2,$p['counts']['existing_parent_sides_preserved']);}
    }

    public function test_historical_members_missing_names_or_changed_anchor_are_not_overwritten(): void
    {
        foreach(['historical','name','anchor_email','anchor_state','anchor_type','foreign_contact','provenance']as$case){
            $s=$this->fixture();
            if($case==='historical')$s['current_ids']=[];
            if($case==='name')$s['members'][0]['mother_name']='';
            if($case==='anchor_email')$s['contacts'][0]['email']='changed@example.test';
            if($case==='anchor_state')$s['representatives'][0]['state']='revoked';
            if($case==='anchor_type')$s['types'][1]['active']=false;
            if($case==='foreign_contact')$s['contacts'][0]['tenant_id']=13;
            if($case==='provenance')$s['ledgers']=[];
            self::assertSame(0,(new LegacyParentContactCompletion)->plan($s)['counts']['eligible'],$case);
        }
    }

    public function test_bad_optional_channels_do_not_hide_a_known_parent_and_original_values_are_retained(): void
    {
        foreach(['email'=>'not-an-email','mobile'=>'-']as$field=>$value){$s=$this->fixture();$s['members'][0]['mother_'.$field]=$value;$before=$s;
            $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(1,$p['counts']['eligible']);self::assertSame(1,$p['counts']['field_review']);
            self::assertNull($p['candidates'][0]['contact'][$field]);self::assertSame([$field],$p['candidates'][0]['omitted_fields']);
            self::assertSame($before,$s);self::assertSame([$field],$p['fieldReviews'][0]['fields']);}
    }

    public function test_an_explicit_omission_audit_allows_the_missing_parent_while_preserving_a_manually_updated_anchor(): void
    {
        $s=$this->fixture();$s['ledgers'][0]['state']='review';$s['ledgers'][0]['reason']='invalid_email';$s['ledgers'][0]['selected_representative_id']=null;
        $s['members'][0]['mother_email']='old-invalid-email';$s['contacts'][0]['email']='manually-corrected@example.test';
        self::assertSame(0,(new LegacyParentContactCompletion)->plan($s)['counts']['eligible']);
        $s['omitted_history']=[['object_id'=>1,'after_value'=>json_encode(['operation'=>'parent_contact_fallback_20261202','unmigrated_legacy_parent_sides'=>['mother']])]];
        $before=$s;$p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(1,$p['counts']['eligible']);self::assertSame(20,$p['candidates'][0]['anchor_id']);
        self::assertSame(1,$p['counts']['field_review']);self::assertSame($before,$s);
    }

    public function test_a_named_minor_parent_omitted_for_invalid_email_can_be_recorded_without_changing_self_billing(): void
    {
        $s=$this->fixture();$s['representatives']=[];$s['contacts']=[];$s['members'][0]['billing_recipient_mode']='self';$s['members'][0]['billing_representative_id']=null;
        $s['ledgers'][0]['state']='review';$s['ledgers'][0]['reason']='invalid_email';$s['members'][0]['mother_email']='old-invalid-email';
        $s['members'][0]['father_name']=null;$s['members'][0]['father_email']=null;$s['members'][0]['father_mobile']=null;
        $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(1,$p['counts']['eligible']);self::assertTrue($p['candidates'][0]['is_legal']);
        self::assertNull($p['candidates'][0]['contact']['email']);self::assertNull($p['candidates'][0]['anchor_id']);
    }

    public function test_removed_or_retyped_relationships_are_not_resurrected_from_legacy_fields(): void
    {
        foreach([99,20]as$id){$s=$this->fixture();$s['history'][]=['object_id'=>$id,'before_value'=>json_encode(['member_id'=>1,'relation_type_id'=>1]),'after_value'=>null];
            $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(0,$p['counts']['eligible']);self::assertSame('previous_parent_relation_removed_or_retyped',$p['review'][0]['reason']);}
    }

    public function test_adult_self_payers_receive_contacts_without_legal_status_or_a_new_payer_selection(): void
    {
        foreach([['migrated','self'],['review','invalid_email']]as[$state,$reason]){
            $s=$this->fixture();$s['members'][0]['birth_date']='1980-02-20';$s['members'][0]['billing_recipient_mode']='self';$s['members'][0]['billing_representative_id']=null;
            $s['representatives']=[];$s['contacts']=[];$s['ledgers'][0]['state']=$state;$s['ledgers'][0]['reason']=$reason;
            $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(2,$p['counts']['eligible']);
            foreach($p['candidates']as$c){self::assertFalse($c['is_legal']);self::assertNull($c['anchor_id']);}
            $s['members'][0]['birth_date']='2012-03-01';self::assertSame(0,(new LegacyParentContactCompletion)->plan($s)['counts']['eligible']);
        }
    }

    public function test_first_canonical_contacts_cannot_disable_an_existing_unreviewed_legacy_login(): void
    {
        $s=$this->fixture();$s['members'][0]['birth_date']='1980-01-01';$s['members'][0]['billing_recipient_mode']='self';$s['members'][0]['billing_representative_id']=null;
        $s['representatives']=[];$s['contacts']=[];$s['ledgers'][0]['reason']='self';
        $s['account_links']=[['tenant_id'=>12,'member_id'=>1,'kind'=>'parent','state'=>'approved','source'=>'verified_parent_login','representative_id'=>null,'reviewed_by'=>null]];
        $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(0,$p['counts']['eligible']);self::assertSame('existing_legacy_access_requires_separate_cutover',$p['review'][0]['reason']);
        $s['account_links'][0]['reviewed_by']=106;self::assertSame(2,(new LegacyParentContactCompletion)->plan($s)['counts']['eligible']);
    }

    public function test_a_named_parent_without_email_or_phone_can_be_recorded_without_inventing_channels(): void
    {
        $s=$this->fixture();$s['members'][0]['mother_email']=null;$s['members'][0]['mother_mobile']=null;
        $p=(new LegacyParentContactCompletion)->plan($s);self::assertSame(1,$p['counts']['eligible']);
        self::assertNull($p['candidates'][0]['contact']['email']);self::assertNull($p['candidates'][0]['contact']['mobile']);
    }

    public function test_identical_parent_names_and_an_existing_other_relationship_require_review(): void
    {
        $s=$this->fixture();$s['members'][0]['mother_name']=$s['members'][0]['father_name'];
        self::assertSame('indistinguishable_parent_names',(new LegacyParentContactCompletion)->plan($s)['review'][0]['reason']);
        $s=$this->fixture();$s['types'][]=['id'=>3,'tenant_id'=>12,'code'=>'authorized_contact','active'=>true];
        $s['contacts'][]=['id'=>31,'tenant_id'=>12,'kind'=>'person','name'=>'Mother Example','email'=>'mother@example.test','mobile'=>'+41791234567'];
        $s['representatives'][]=['id'=>21,'tenant_id'=>12,'member_id'=>1,'contact_id'=>31,'relation_type_id'=>3];
        self::assertSame('contact_already_recorded_under_another_relation',(new LegacyParentContactCompletion)->plan($s)['review'][0]['reason']);
    }
}
