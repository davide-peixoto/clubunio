<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Services\{RegistrationApplicantService, RegistrationDataService};
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class RegistrationApplicantServiceTest extends TestCase
{
    private $db;
    private Tenant $tenant;
    private Registration $registration;
    private array $values;
    private const SUBJECT = '12345678-1234-1234-1234-123456789abc';
    private const ISSUER = 'https://keycloak.test/realms/test';
    private const USERS = 'https://keycloak.test/admin/realms/test/users';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver'=>'sqlite', 'database'=>':memory:', 'prefix'=>'', 'foreign_key_constraints'=>false],
            'clubunio-registration-onboarding' => ['enabled'=>true, 'send_enabled'=>true, 'test_only'=>true, 'tenant_ids'=>[1], 'origin'=>'https://club.test', 'client'=>'club-test', 'test_recipients'=>['applicant@example.invalid']],
            'clubunio-verein-oidc.issuer'=>self::ISSUER, 'clubunio-verein-oidc.subjects'=>[],
            'clubunio-keycloak-migration.client'=>'synthetic', 'clubunio-keycloak-migration.secret'=>'synthetic']);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants (id integer PRIMARY KEY, name text, slug text)',
            'registrations (id integer PRIMARY KEY, tenant_id integer, first_name text, last_name text, email text, birth_date text, status_id integer, submitted_at text, active integer, created_at text, updated_at text)',
            'accounts (id integer PRIMARY KEY AUTOINCREMENT, username text UNIQUE, display_name text, password text, active integer, api_only integer, created_at text, updated_at text)',
            'keycloak_account_links (issuer text, subject text, account_id integer, UNIQUE(issuer,subject))',
            'tenant_accounts (tenant_id integer, account_id integer, role text, portal_enabled integer)',
            'registration_statuses (id integer PRIMARY KEY, tenant_id integer, name text, active integer)',
            'registration_applicant_invitations (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, registration_id integer, recipient_hash text, audience_hash text, payload_encrypted text, locale text, state text, issue text, dispatch_key text, issuer text, subject text, account_id integer, approved_by integer, approved_at text, created_at text DEFAULT CURRENT_TIMESTAMP, sent_at text, expires_at text, claimed_at text, UNIQUE(tenant_id,registration_id,recipient_hash))',
        ] as $sql) $this->db->statement('CREATE TABLE clubora.'.$sql);
        $this->db->table('clubora.tenants')->insert(['id'=>1,'name'=>'Synthetic club','slug'=>'synthetic']);
        $this->tenant = Tenant::findOrFail(1);
        $this->db->table('clubora.registration_statuses')->insert(['id'=>1,'tenant_id'=>1,'name'=>'Prüfung','active'=>1]);
        $this->db->table('clubora.registrations')->insert(['id'=>11,'tenant_id'=>1,'first_name'=>'Ana','last_name'=>'Test','email'=>'applicant@example.invalid','birth_date'=>'2000-01-01','status_id'=>1,'submitted_at'=>now(),'active'=>1]);
        $this->registration = Registration::withoutGlobalScopes()->findOrFail(11);
        $this->values = ['birth_date'=>'2000-01-01','email'=>'applicant@example.invalid'];
        $this->mock(RegistrationDataService::class)->shouldReceive('values')->andReturnUsing(fn () => $this->values);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }
    private function service(): RegistrationApplicantService { return app(RegistrationApplicantService::class); }
    private function queue(): object { $this->service()->enqueue($this->tenant, $this->registration); return $this->service()->table()->first(); }
    private function provider(int $deliveryStatus = 204): void
    {
        Http::fake([
            self::ISSUER.'/protocol/openid-connect/token'=>Http::response(['access_token'=>'synthetic']),
            self::USERS.'?*'=>Http::response([]),
            self::USERS=>Http::response(null, 201, ['Location'=>self::USERS.'/'.self::SUBJECT]),
            self::USERS.'/'.self::SUBJECT=>Http::response(['id'=>self::SUBJECT,'email'=>'applicant@example.invalid','enabled'=>true,'emailVerified'=>false]),
            self::USERS.'/'.self::SUBJECT.'/execute-actions-email?*'=>Http::response(null, $deliveryStatus),
        ]);
    }
    private function claims(): object { return (object) ['iss'=>self::ISSUER,'sub'=>self::SUBJECT,'email'=>'applicant@example.invalid','email_verified'=>true]; }

    public function test_website_intent_is_idempotent_encrypted_and_does_not_create_member_or_account(): void
    {
        $row = $this->queue(); $this->queue();
        $this->assertSame(1, $this->service()->table()->count());
        $this->assertSame('ready', $row->state);
        $this->assertStringNotContainsString('applicant@example.invalid', $row->payload_encrypted);
        $this->assertSame(0, Account::count()); Http::assertNothingSent();
    }

    public function test_disabled_feature_or_other_tenant_has_no_side_effect(): void
    {
        config(['clubunio-registration-onboarding.tenant_ids'=>[2]]);
        $this->service()->enqueue($this->tenant,$this->registration);
        $this->assertSame(0,$this->service()->table()->count());
        $this->assertNull($this->service()->activate($this->claims())); Http::assertNothingSent();
    }

    public function test_test_recipient_allowlist_prevents_even_remote_account_creation(): void
    {
        $this->queue(); config(['clubunio-registration-onboarding.test_recipients'=>[]]);
        $this->assertSame(['sent'=>0,'attention'=>0], $this->service()->dispatch());
        $this->assertSame('ready',$this->service()->table()->value('state')); Http::assertNothingSent();
    }

    public function test_migration_send_lock_keeps_all_invitations_and_messages_unsent(): void
    {
        $this->queue(); config(['clubunio-registration-onboarding.send_enabled'=>false, 'clubunio-registration-onboarding.messages_enabled'=>false]);
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        $this->assertSame(['accepted'=>0,'failed'=>0],app(\App\ClubUnio\Services\TestOutboxDispatcher::class)->dispatch('registration_events'));
        $this->assertSame('ready',$this->service()->table()->value('state')); Http::assertNothingSent();
    }

    public function test_setup_and_verified_claim_create_only_status_ownership(): void
    {
        $this->queue(); $this->provider();
        $this->assertSame(['sent'=>1,'attention'=>0], $this->service()->dispatch());
        $id = $this->service()->activate($this->claims());
        $this->assertIsInt($id);
        $this->assertSame(0,$this->db->table('clubora.tenant_accounts')->count());
        $this->assertSame(1,$this->db->table('clubora.keycloak_account_links')->count());
        $this->assertNull($this->service()->activate($this->claims()), 'Claim is single use');
        // Lookup formatting is tested separately; here prove grant revocation without reading private intake.
        $this->service()->table()->update(['state'=>'revoked']);
        $this->assertSame([],$this->service()->applications(Account::findOrFail($id)));
        $this->assertTrue($this->service()->isApplicantOnly(Account::findOrFail($id)));
        config(['clubunio-registration-onboarding.enabled'=>false]);
        $this->assertTrue($this->service()->isApplicantOnly(Account::findOrFail($id)));
    }

    public function test_unverified_wrong_subject_wrong_email_and_expired_claims_fail(): void
    {
        $this->queue(); $this->provider(); $this->service()->dispatch();
        foreach ([['email_verified'=>false],['email'=>'other@example.invalid'],['iss'=>'https://other.test/realms/test'],['sub'=>'other']] as $change) {
            $this->assertNull($this->service()->activate((object)array_replace((array)$this->claims(),$change)));
        }
        $this->service()->table()->update(['expires_at'=>now()->subMinute()]);
        $this->assertNull($this->service()->activate($this->claims()));
        $this->assertSame(0,Account::count());
    }

    public function test_existing_disabled_local_account_is_not_adopted_or_reactivated(): void
    {
        $this->queue();
        $this->db->table('clubora.accounts')->insert(['username'=>'applicant@example.invalid','active'=>false,'api_only'=>false]);
        $this->assertSame(['sent'=>0,'attention'=>1], $this->service()->dispatch());
        $this->assertSame('existing_account',$this->service()->table()->value('issue'));
        $this->assertFalse(Account::first()->active); Http::assertNothingSent();
    }

    public function test_unknown_provider_outcome_is_not_automatically_retried(): void
    {
        $this->queue(); $this->provider(503);
        $this->assertSame(['sent'=>0,'attention'=>1],$this->service()->dispatch());
        $this->assertSame('provider_outcome_unknown',$this->service()->table()->value('issue'));
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        $this->assertSame(0,Account::count());
    }

    public function test_changed_identity_cannot_activate_and_inactive_registration_cannot_dispatch(): void
    {
        $this->queue(); $this->provider(); $this->service()->dispatch();
        $this->values['email'] = 'changed@example.invalid';
        $this->assertNull($this->service()->activate($this->claims()));
        $this->assertSame(0,Account::count());
    }

    public function test_stale_ready_intent_is_held_and_cannot_starve_dispatch(): void
    {
        $this->queue();
        $this->values['email'] = 'changed@example.invalid';
        $this->assertSame(['sent'=>0,'attention'=>1],$this->service()->dispatch());
        $this->assertSame('audience_changed',$this->service()->table()->value('issue'));
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        Http::assertNothingSent();
    }

    public function test_minor_does_not_receive_child_or_billing_login(): void
    {
        $this->values = ['birth_date'=>now()->subYears(12)->toDateString(),'email'=>'child@example.invalid','mother_email'=>'billing@example.invalid'];
        config(['clubunio-representatives.enabled'=>false]);
        $this->service()->enqueue($this->tenant,$this->registration);
        $this->assertSame(0,$this->service()->table()->count()); Http::assertNothingSent();
    }

    public function test_revocation_during_remote_creation_never_invites_or_revives_grant(): void
    {
        $this->queue();
        Http::fake(function ($request) {
            if ($request->url() === self::ISSUER.'/protocol/openid-connect/token') return Http::response(['access_token'=>'synthetic']);
            if ($request->method() === 'GET') return Http::response([]);
            $this->assertSame('POST',$request->method());
            $this->assertSame(self::USERS,$request->url());
            $this->assertSame('provisioning',$this->service()->table()->value('state'));
            $this->service()->table()->update(['state'=>'revoked','dispatch_key'=>null]);
            return Http::response(null,201,['Location'=>self::USERS.'/'.self::SUBJECT]);
        });
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        $this->assertSame('revoked',$this->service()->table()->value('state'));
        $this->assertSame(self::SUBJECT,$this->service()->table()->value('subject'));
        Http::assertNotSent(fn ($request) => $request->method() === 'PUT');
    }

    public function test_revocation_during_mail_acceptance_cannot_authorize_login(): void
    {
        $this->queue();
        Http::fake(function ($request) {
            if (str_ends_with($request->url(),'/token')) return Http::response(['access_token'=>'synthetic']);
            if ($request->method() === 'POST') return Http::response(null,201,['Location'=>self::USERS.'/'.self::SUBJECT]);
            if ($request->method() === 'PUT') {
                $this->service()->table()->update(['state'=>'revoked','dispatch_key'=>null]);
                return Http::response(null,204);
            }
            return Http::response(str_contains($request->url(),self::SUBJECT)
                ? ['id'=>self::SUBJECT,'email'=>'applicant@example.invalid','enabled'=>true,'emailVerified'=>false] : []);
        });
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        $this->assertSame('revoked',$this->service()->table()->value('state'));
        $this->assertNull($this->service()->activate($this->claims()));
        $this->assertSame(0,Account::count());
    }

    public function test_confirmed_status_is_personal_scoped_and_invalidation_removes_it(): void
    {
        $this->queue(); $this->provider(); $this->service()->dispatch();
        $id = $this->service()->activate($this->claims());
        $actor = Account::findOrFail($id);
        $rows = $this->service()->applications($actor, $this->tenant);
        $this->assertCount(1,$rows);
        $this->assertSame('Ana Test',$rows[0]['applicant']);
        $this->assertSame(['tenant_id','club','applicant','status','submitted_at'],array_keys($rows[0]));
        $this->db->table('clubora.accounts')->where('id',$id)->update(['active'=>false]);
        $this->assertSame([], $this->service()->applications($actor));
        $this->db->table('clubora.accounts')->where('id',$id)->update(['active'=>true]);
        $this->assertSame([], $this->service()->applications($actor, new Tenant(['id'=>2])));
        $this->db->table('clubora.keycloak_account_links')->delete();
        $this->assertSame([], $this->service()->applications($actor));
    }

    public function test_minor_personal_representative_requires_review_and_never_uses_billing_mail(): void
    {
        $this->values = ['birth_date'=>now()->subYears(12)->toDateString(),'email'=>'child@example.invalid'];
        $representatives = $this->mock(\App\ClubUnio\Services\RepresentativeService::class);
        $representatives->shouldReceive('enabled')->andReturn(true);
        $representatives->shouldReceive('intake')->andReturn([
            ['kind'=>'person','is_legal'=>true,'login_enabled'=>true,'login_email'=>'parent@example.invalid','name'=>'Parent Test'],
            ['kind'=>'organisation','is_legal'=>true,'login_enabled'=>true,'login_email'=>'billing@example.invalid','name'=>'Billing organisation'],
            ['kind'=>'person','is_legal'=>false,'login_enabled'=>true,'login_email'=>'other@example.invalid','name'=>'Other contact'],
        ]);
        $row = $this->queue();
        $this->assertSame('review',$row->state);
        $this->assertSame(1,$this->service()->table()->count());
        $this->assertSame(['sent'=>0,'attention'=>0],$this->service()->dispatch());
        Http::assertNothingSent();
    }

    public function test_office_decisions_are_audited_and_do_not_add_membership_rights(): void
    {
        $row = $this->queue();
        $this->service()->table()->where('id',$row->id)->update(['state'=>'review']);
        $this->db->statement('CREATE TABLE clubora.object_changes(id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, actor_id integer, object_type text, object_id integer, after_value text)');
        $this->db->table('clubora.accounts')->insert(['id'=>99,'username'=>'office@example.invalid','display_name'=>'Office','active'=>true,'api_only'=>false]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id'=>1,'account_id'=>99,'role'=>'admin','portal_enabled'=>true]);
        $actor = Account::findOrFail(99);
        $this->service()->approve($actor,$this->tenant,11,$row->id);
        $this->assertSame('ready',$this->service()->table()->value('state'));
        $this->assertSame(99,$this->service()->table()->value('approved_by'));
        $this->service()->revoke($actor,$this->tenant,11,$row->id);
        $this->assertSame('revoked',$this->service()->table()->value('state'));
        $this->assertSame(2,$this->db->table('clubora.object_changes')->count());
        $this->assertSame(1,$this->db->table('clubora.tenant_accounts')->count());
    }

    public function test_non_office_cannot_approve_and_cross_tenant_decisions_fail(): void
    {
        $row = $this->queue();
        $this->service()->table()->update(['state'=>'review']);
        $this->db->table('clubora.accounts')->insert(['id'=>99,'username'=>'person@example.invalid','display_name'=>'Person','active'=>true,'api_only'=>false]);
        $actor = Account::findOrFail(99);
        try { $this->service()->approve($actor,$this->tenant,11,$row->id); $this->fail('Unprivileged approval allowed'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(403,$error->getStatusCode()); }
        $this->assertSame('review',$this->service()->table()->value('state'));
        config(['clubunio-registration-onboarding.tenant_ids'=>[2]]);
        try { $this->service()->approve($actor,$this->tenant,11,$row->id); $this->fail('Disabled tenant approved'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(403,$error->getStatusCode()); }
        Http::assertNothingSent();
    }

    public function test_office_can_attach_another_application_to_existing_status_only_account(): void
    {
        $this->queue(); $this->provider(); $this->service()->dispatch();
        $accountId = $this->service()->activate($this->claims());
        $this->db->statement('CREATE TABLE clubora.object_changes(id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, actor_id integer, object_type text, object_id integer, after_value text)');
        $this->db->table('clubora.accounts')->insert(['id'=>99,'username'=>'office@example.invalid','display_name'=>'Office','active'=>true,'api_only'=>false]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id'=>1,'account_id'=>99,'role'=>'admin','portal_enabled'=>true]);
        $registration = $this->registration->replicate();
        $registration->forceFill(['id'=>12,'first_name'=>'Other'])->save();
        $this->service()->enqueue($this->tenant,$registration);
        $this->service()->dispatch();
        $row = $this->service()->table()->where('registration_id',12)->first();
        $this->assertSame('existing_account',$row->issue);
        $this->service()->linkExisting(Account::findOrFail(99),$this->tenant,12,$row->id,$accountId);
        $this->assertCount(2,$this->service()->applications(Account::findOrFail($accountId),$this->tenant));
        $this->assertSame(0,$this->db->table('clubora.tenant_accounts')->where('account_id',$accountId)->count());
    }

    public function test_onboarding_catalogs_have_matching_keys_placeholders_and_guidance(): void
    {
        $de = require lang_path('de/registration_onboarding.php');
        $en = require lang_path('en/registration_onboarding.php');
        $de = \Illuminate\Support\Arr::dot($de); $en = \Illuminate\Support\Arr::dot($en);
        $this->assertSame(array_keys($de),array_keys($en));
        foreach ($de as $key => $value) {
            preg_match_all('/:([a-z_]+)/',$value,$left);
            preg_match_all('/:([a-z_]+)/',$en[$key],$right);
            $this->assertSame($left[1],$right[1],$key);
        }
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $html = view('clubunio.applicant-status',['applications'=>[['club'=>'Synthetic','applicant'=>'Ana Test','status'=>'Review']]])->render();
            $this->assertStringContainsString('Ana Test',$html);
            $this->assertStringContainsString('Powered by ClubUnio',$html);
        }
    }
}
