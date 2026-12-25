<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\AutomaticClubIdentity;
use Illuminate\Support\Facades\{Crypt,DB,Http};
use Tests\TestCase;

class AutomaticClubIdentityTest extends TestCase
{
    private $db;
    private const ISSUER = 'https://identity.example.invalid/realms/club';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-verein-oidc.automatic_identity_tenant_ids'=>[1], 'clubunio-verein-oidc.issuer'=>self::ISSUER,
            'clubunio-keycloak-backchannel.enabled'=>false,'clubunio-keycloak-backchannel.state_enforced'=>false,
            'clubunio-parent-access.enabled'=>true,'clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[1],
            'clubunio-mobile.bootstrap.enabled'=>false,'clubunio-verein-oidc.invites_enabled'=>true]);
        DB::purge('clubunio'); $this->db=DB::connection('clubunio'); $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants(id integer primary key,slug text,name text)',
            'accounts(id integer primary key,username text,display_name text,password text,active integer,api_only integer,created_at text,updated_at text)',
            'tenant_accounts(id integer primary key,tenant_id integer,account_id integer,role text,portal_enabled integer,access_profile_id integer)',
            'members(id integer primary key,tenant_id integer,first_name text,last_name text,email text,birth_date text,mother_email text,mother_name text,father_email text,father_name text,status_id integer,exit_date text,archived_at text)',
            'member_statuses(id integer primary key,tenant_id integer,ends_membership integer)',
            'account_member_links(id integer primary key,tenant_id integer,account_id integer,member_id integer,kind text,state text,source text,revision integer default 1,representative_id integer,reviewed_by integer,adult_consent_at text,adult_consent_by integer,adult_consent_source text,updated_at text,unique(tenant_id,account_id,member_id,kind))',
            'account_parent_email_proofs(account_id integer primary key,email text,verified_at text,issuer_hash text)',
            'object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)',
            'keycloak_account_links(issuer text,subject text,account_id integer)',
            'mobile_identity_challenges(id text,tenant_id integer,account_id integer,purpose text,state text,delivery_state text)',
            'tenant_settings(tenant_id integer,area text,key text,encrypted_value text)',
            'seasons(id integer primary key,tenant_id integer,legacy_id integer,name text,active integer,starts_on text,ends_on text)',
            'teams(id integer primary key,tenant_id integer,active integer)',
            'team_seasons(id integer primary key,tenant_id integer,team_id integer,season_id integer,active integer)',
            'team_staff(id integer primary key,tenant_id integer,team_season_id integer,member_id integer,staff_function_id integer,active integer)',
            'staff_functions(id integer primary key,tenant_id integer,code text,name text,active integer)',
            'technical_leads(id integer primary key,tenant_id integer,team_season_id integer,member_id integer,active integer)',
            'canonical_contacts(id integer primary key,tenant_id integer,kind text,name text,contact_name text,email text,login_email text)',
            'member_representatives(id integer primary key,tenant_id integer,member_id integer,contact_id integer,state text,approved_by integer,approved_at text,login_enabled integer,is_legal integer,right_view integer,right_schedule integer,right_documents integer,right_billing integer,right_update integer,valid_from text,valid_until text)',
        ] as $sql) $this->db->statement('CREATE TABLE clubora.'.$sql);
        $this->insert('tenants',['id'=>1,'slug'=>'synthetic','name'=>'Synthetic']);
        $this->insert('accounts',['id'=>1,'username'=>'member@example.invalid','display_name'=>'Ana Sample','password'=>'unusable','active'=>false,'api_only'=>false]);
        $this->insert('tenant_accounts',['id'=>1,'tenant_id'=>1,'account_id'=>1,'role'=>'member','portal_enabled'=>false]);
        $this->insert('keycloak_account_links',['issuer'=>self::ISSUER,'subject'=>'exact-subject','account_id'=>1]);
        $this->insert('mobile_identity_challenges',['id'=>'request','tenant_id'=>1,'account_id'=>1,'purpose'=>'register','state'=>'completed','delivery_state'=>'sent']);
        $this->insert('object_changes',['tenant_id'=>1,'actor_id'=>1,'object_type'=>'accounts','object_id'=>1,'after_value'=>'{"event":"keycloak_app_registration"}']);
        $this->insert('members',['id'=>1,'tenant_id'=>1,'first_name'=>'Ana','last_name'=>'Sample','email'=>'member@example.invalid','birth_date'=>'1990-01-01']);
        $this->insert('seasons',['id'=>1,'tenant_id'=>1,'legacy_id'=>null,'active'=>true,'name'=>'Current']);
        $this->insert('tenant_settings',['tenant_id'=>1,'area'=>'general','key'=>'SaisonID','encrypted_value'=>Crypt::encryptString('1')]);
        $this->insert('teams',['id'=>1,'tenant_id'=>1,'active'=>true]);
        $this->insert('team_seasons',['id'=>1,'tenant_id'=>1,'team_id'=>1,'season_id'=>1,'active'=>true]);
        $this->insert('staff_functions',['id'=>1,'tenant_id'=>1,'code'=>'TRAINER','name'=>'Trainer','active'=>true]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio');parent::tearDown(); }
    private function insert(string $table,array $row): void { $this->db->table('clubora.'.$table)->insert($row); }
    private function claims(array $changes=[]): object { return (object) array_replace(['iss'=>self::ISSUER,'sub'=>'exact-subject','email'=>'member@example.invalid','email_verified'=>true,'given_name'=>'Ana','family_name'=>'Sample'],$changes); }
    private function login(array $changes=[]): void { app(AutomaticClubIdentity::class)->verifiedLogin(Account::findOrFail(1),$this->claims($changes)); }
    private function membership(): object { return $this->db->table('clubora.tenant_accounts')->where('id',1)->first(); }

    public function test_verified_known_member_activates_exact_link_once_without_manual_review(): void
    {
        $this->login(); $this->assertTrue(Account::find(1)->active);$this->assertSame(1,$this->membership()->portal_enabled);
        $link=$this->db->table('clubora.account_member_links')->sole();$this->assertSame(1,$link->member_id);$this->assertSame('self',$link->kind);$this->assertSame('approved',$link->state);
        $count=$this->db->table('clubora.object_changes')->count();$this->login();$this->assertSame($count,$this->db->table('clubora.object_changes')->count());
        $this->assertSame(1,$this->db->table('clubora.account_member_links')->count());Http::assertNothingSent();
    }

    public function test_unverified_wrong_subject_email_or_names_do_not_activate(): void
    {
        foreach ([['email_verified'=>false],['sub'=>'other'],['iss'=>'https://other.invalid'],['email'=>'unknown@example.invalid'],['given_name'=>'Different']] as $changes) {
            $this->login($changes);$this->assertFalse(Account::find(1)->active);$this->assertSame(0,$this->db->table('clubora.account_member_links')->count());
        }
    }

    public function test_unknown_and_ambiguous_member_matches_fail_closed(): void
    {
        $service=app(AutomaticClubIdentity::class);$t=Tenant::find(1);
        $this->assertNull($service->candidates($t,'unknown@example.invalid','Ana','Sample'));
        $this->insert('members',['id'=>2,'tenant_id'=>1,'first_name'=>'Ana','last_name'=>'Sample','email'=>'member@example.invalid']);
        $this->assertNull($service->candidates($t,'member@example.invalid','Ana','Sample'));$this->login();$this->assertFalse(Account::find(1)->active);
    }

    public function test_trainer_role_is_added_and_removed_from_current_assignment_at_login(): void
    {
        $this->insert('team_staff',['id'=>1,'tenant_id'=>1,'team_season_id'=>1,'member_id'=>1,'staff_function_id'=>1,'active'=>true]);
        $this->login();$this->assertSame('trainer',$this->membership()->role);
        $this->db->table('clubora.team_staff')->update(['active'=>false]);$this->login();$this->assertSame('member',$this->membership()->role);
        $this->db->table('clubora.team_staff')->update(['active'=>true]);$this->login();$this->assertSame('trainer',$this->membership()->role);
        $this->db->table('clubora.staff_functions')->update(['active'=>false]);$this->login();$this->assertSame('member',$this->membership()->role);
    }

    public function test_technical_lead_is_derived_and_removed_while_manual_special_roles_are_preserved(): void
    {
        $this->insert('technical_leads',['id'=>1,'tenant_id'=>1,'team_season_id'=>1,'member_id'=>1,'active'=>true]);
        $this->login();$this->assertSame('technical_lead',$this->membership()->role);
        $this->db->table('clubora.technical_leads')->update(['active'=>false]);$this->login();$this->assertSame('member',$this->membership()->role);
        foreach (['admin','office','profile'] as $role) {
            $this->db->table('clubora.tenant_accounts')->update(['role'=>$role,'access_profile_id'=>$role==='profile'?99:null,'portal_enabled'=>$role!=='profile']);
            $this->login();$this->assertSame($role,$this->membership()->role);
            if ($role==='profile') {$this->assertSame(99,$this->membership()->access_profile_id);$this->assertSame(0,$this->membership()->portal_enabled);}
        }
    }

    public function test_removed_member_loses_automatic_link_and_coach_role(): void
    {
        $this->insert('team_staff',['id'=>1,'tenant_id'=>1,'team_season_id'=>1,'member_id'=>1,'staff_function_id'=>1,'active'=>true]);
        $this->login();$this->db->table('clubora.members')->update(['exit_date'=>'2000-01-01']);$this->login();
        $this->assertSame('member',$this->membership()->role);$this->assertSame('revoked',$this->db->table('clubora.account_member_links')->sole()->state);
        $this->db->table('clubora.members')->update(['exit_date'=>null]);$this->login();
        $this->assertSame('approved',$this->db->table('clubora.account_member_links')->sole()->state);$this->assertSame('trainer',$this->membership()->role);
    }

    public function test_explicit_suspension_and_link_revocation_are_not_undone(): void
    {
        $this->login();$this->db->table('clubora.accounts')->update(['active'=>false]);$this->login();$this->assertFalse(Account::find(1)->active);
        $this->db->table('clubora.accounts')->update(['active'=>true]);$this->db->table('clubora.tenant_accounts')->update(['portal_enabled'=>false]);$this->login();$this->assertSame(0,$this->membership()->portal_enabled);
        $this->db->table('clubora.tenant_accounts')->update(['portal_enabled'=>true]);$this->db->table('clubora.account_member_links')->update(['state'=>'revoked']);$this->login();$this->assertSame('revoked',$this->db->table('clubora.account_member_links')->sole()->state);
    }

    public function test_ordinary_disabled_account_without_registration_provenance_is_not_activated(): void
    {
        $this->db->table('clubora.object_changes')->delete();$this->login();$this->assertFalse(Account::find(1)->active);
        $this->assertSame(0,$this->db->table('clubora.account_member_links')->count());
    }

    public function test_existing_verified_active_user_gains_missing_club_membership_without_changing_other_roles(): void
    {
        $this->db->table('clubora.tenant_accounts')->delete();$this->db->table('clubora.accounts')->update(['active'=>true]);
        $this->insert('tenants',['id'=>2,'slug'=>'other','name'=>'Other']);
        $this->insert('tenant_accounts',['id'=>2,'tenant_id'=>2,'account_id'=>1,'role'=>'office','portal_enabled'=>true]);
        $this->login();
        $membership=$this->db->table('clubora.tenant_accounts')->where('tenant_id',1)->where('account_id',1)->sole();
        $this->assertSame('member',$membership->role);$this->assertSame(1,$membership->portal_enabled);
        $this->assertSame('office',$this->db->table('clubora.tenant_accounts')->where('tenant_id',2)->sole()->role);
        $this->assertSame('approved',$this->db->table('clubora.account_member_links')->sole()->state);
        $count=$this->db->table('clubora.object_changes')->count();$this->login();$this->assertSame($count,$this->db->table('clubora.object_changes')->count());
    }

    public function test_missing_club_membership_does_not_reactivate_a_disabled_user(): void
    {
        $this->db->table('clubora.tenant_accounts')->delete();$this->login();
        $this->assertFalse(Account::find(1)->active);$this->assertSame(0,$this->db->table('clubora.tenant_accounts')->count());
        $this->assertSame(0,$this->db->table('clubora.account_member_links')->count());
    }

    public function test_active_account_with_closed_portal_is_not_reopened_by_an_old_registration_marker(): void
    {
        $this->db->table('clubora.accounts')->update(['active'=>true]);$this->login();
        $this->assertSame(0,$this->membership()->portal_enabled);$this->assertSame(0,$this->db->table('clubora.account_member_links')->count());
    }

    public function test_existing_identity_without_membership_needs_a_match_and_can_join_as_parent(): void
    {
        $this->db->table('clubora.tenant_accounts')->delete();$this->db->table('clubora.accounts')->update(['active'=>true]);
        $this->db->table('clubora.members')->update(['email'=>null]);$this->login();
        $this->assertSame(0,$this->db->table('clubora.tenant_accounts')->count());$this->assertSame(0,$this->db->table('clubora.account_member_links')->count());
        $this->db->table('clubora.members')->update(['first_name'=>'Child','birth_date'=>'2016-01-01','mother_email'=>'member@example.invalid','mother_name'=>'Ana Sample']);
        $this->login();$link=$this->db->table('clubora.account_member_links')->sole();
        $this->assertSame('parent',$link->kind);$this->assertSame('approved',$link->state);$this->assertSame(1,$this->db->table('clubora.tenant_accounts')->sole()->portal_enabled);
    }

    public function test_unreviewed_matching_self_candidate_is_approved_but_a_manual_hold_wins(): void
    {
        $this->insert('account_member_links',['id'=>1,'tenant_id'=>1,'account_id'=>1,'member_id'=>1,'kind'=>'self','state'=>'pending','source'=>'legacy_candidate']);
        $this->login();$this->assertTrue(Account::find(1)->active);$this->assertSame('approved',$this->db->table('clubora.account_member_links')->sole()->state);
        $this->db->table('clubora.account_member_links')->update(['state'=>'pending','reviewed_by'=>1]);$this->login();
        $this->assertSame('pending',$this->db->table('clubora.account_member_links')->sole()->state);
    }

    public function test_verified_parent_is_linked_to_minor_without_a_manual_login_approval(): void
    {
        $this->db->table('clubora.members')->update(['email'=>null,'first_name'=>'Child','birth_date'=>'2016-01-01','mother_email'=>'member@example.invalid','mother_name'=>'Ana Sample']);
        $this->login();$link=$this->db->table('clubora.account_member_links')->sole();$this->assertTrue(Account::find(1)->active);
        $this->assertSame('parent',$link->kind);$this->assertSame('approved',$link->state);$this->assertSame('member',$this->membership()->role);
    }

    public function test_shared_minor_address_needs_full_legal_anchor_and_never_grants_self(): void
    {
        $email='member@example.invalid';
        $this->db->table('clubora.members')->update(['first_name'=>'Child','birth_date'=>'2016-01-01']);
        $this->insert('members',['id'=>2,'tenant_id'=>1,'first_name'=>'Sibling','last_name'=>'Sample','birth_date'=>'2017-01-01','email'=>$email]);
        foreach ([1=>'Sample Ana',2=>'Ana'] as $id=>$name) {
            $this->insert('canonical_contacts',compact('id','name','email')+['tenant_id'=>1,'kind'=>'person','login_email'=>$email]);
            $this->insert('member_representatives',compact('id')+['tenant_id'=>1,'member_id'=>$id,'contact_id'=>$id,'state'=>'approved','approved_by'=>2,'approved_at'=>'2026-01-01','login_enabled'=>true,'is_legal'=>true,'right_view'=>false]);
        }
        $match=fn ($last='Sample')=>app(AutomaticClubIdentity::class)->candidates(Tenant::find(1),$email,'Ana',$last);
        $this->assertNull($match('Other'));
        $anchor=$this->db->table('clubora.canonical_contacts')->where('id',1);
        $anchor->update(['name'=>'Ana']);
        $this->assertNull($match());
        $anchor->update(['name'=>'Ana Sample']);
        $rep=$this->db->table('clubora.member_representatives')->where('id',2);
        $rep->update(['login_enabled'=>false]);
        $this->assertNull($match());
        $rep->update(['login_enabled'=>true]);
        $this->assertSame(['member_id'=>null,'child_ids'=>[1,2]],$match());
        $this->login();
        $this->assertSame(['parent','parent'],$this->db->table('clubora.account_member_links')->pluck('kind')->all());
        $this->insert('members',['id'=>3,'tenant_id'=>1,'first_name'=>'Other','last_name'=>'Adult','birth_date'=>'1980-01-01','email'=>$email]);
        $this->assertNull($match());
    }

    public function test_canonical_parent_cutover_ignores_stale_legacy_email_and_tracks_revocation(): void
    {
        $this->db->table('clubora.members')->update(['email'=>null,'first_name'=>'Child','birth_date'=>'2016-01-01','mother_email'=>'stale@example.invalid','mother_name'=>'Stale Parent']);
        $this->insert('canonical_contacts',['id'=>1,'tenant_id'=>1,'kind'=>'person','name'=>'Ana Sample','email'=>'member@example.invalid','login_email'=>'member@example.invalid']);
        $this->insert('member_representatives',['id'=>1,'tenant_id'=>1,'member_id'=>1,'contact_id'=>1,'state'=>'approved','approved_by'=>2,'approved_at'=>'2026-01-01','login_enabled'=>true,'is_legal'=>true,'right_view'=>false]);
        $service=app(AutomaticClubIdentity::class);$this->assertNull($service->candidates(Tenant::find(1),'stale@example.invalid','Stale','Parent'));
        $this->login();$link=$this->db->table('clubora.account_member_links')->sole();$this->assertSame(1,$link->representative_id);$this->assertSame('approved',$link->state);
        $this->db->table('clubora.member_representatives')->update(['state'=>'revoked']);$this->assertNull($service->candidates(Tenant::find(1),'member@example.invalid','Ana','Sample'));
    }

    public function test_other_tenant_is_not_activated_and_unknown_registration_creates_nothing(): void
    {
        config(['clubunio-verein-oidc.automatic_identity_tenant_ids'=>[]]);$this->login();$this->assertFalse(Account::find(1)->active);
        config(['clubunio-verein-oidc.automatic_identity_tenant_ids'=>[1],'clubunio-verein-oidc.only'=>true,'clubunio-verein-oidc.enabled'=>true,
            'clubunio-mobile.public_identity'=>['enabled'=>true,'registration_enabled'=>true,'keycloak_registration_enabled'=>true,'origins'=>['https://club.test'],'tenant_slugs'=>['synthetic']],
            'clubunio-verein-oidc.origin'=>'https://club.test','clubunio-verein-oidc.client'=>'club',
            'clubunio-registration-onboarding.origin'=>'https://club.test','clubunio-registration-onboarding.client'=>'club',
            'clubunio-keycloak-migration.client'=>'synthetic','clubunio-keycloak-migration.secret'=>'synthetic',
            'clubunio-domains.hosts'=>[],'clubunio-domains.central_hosts'=>['club.test']]);
        $request=\Illuminate\Http\Request::create('https://club.test/register','POST',['email'=>'unknown@example.invalid','first_name'=>'Unknown','last_name'=>'Person','password'=>'Synthetic-Password-42!','request_key'=>'22345678-1234-4234-8234-123456789abc']);
        $request->attributes->set('mobile.public.origin','https://club.test');$request->attributes->set('mobile.public.tenant',Tenant::find(1));
        $this->assertTrue(app(\App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->register($request)['accepted']);
        app()->setLocale('de');$request->headers->set('Accept-Language','en');
        $reply=app(\App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->register($request);
        $this->assertSame('en',app()->getLocale());$this->assertSame((require base_path('lang/en/identity_registration.php'))['automatic_accepted'],$reply['message']);
        $this->assertSame(1,Account::count());$this->assertSame(1,$this->db->table('clubora.mobile_identity_challenges')->count());Http::assertNothingSent();
    }
}
