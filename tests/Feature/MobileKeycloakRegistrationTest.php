<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MobileKeycloakRegistration, MobilePublicIdentityPolicy};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\KeycloakMigrationGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Hash, Http};
use Tests\TestCase;

class MobileKeycloakRegistrationTest extends TestCase
{
    private const ORIGIN = 'https://club.test';
    private const USERS = 'https://keycloak.test/admin/realms/test/users';
    private const SUBJECT = '12345678-1234-1234-1234-123456789abc';
    private const PASSWORD = 'Synthetic-Password-42!';
    private $db;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>false],
            'cache.default'=>'array','hashing.bcrypt.rounds'=>4,'clubunio-mobile.bootstrap.enabled'=>false,
            'clubunio-mobile.public_identity'=>['enabled'=>true,'registration_enabled'=>true,'keycloak_registration_enabled'=>true,
                'origins'=>[self::ORIGIN],'tenant_slugs'=>['synthetic'],'mail_enabled'=>false,'password_reset_enabled'=>true,'email_enrollment_enabled'=>true],
            'clubunio-verein-oidc'=>['only'=>true,'enabled'=>true,'origin'=>self::ORIGIN,'client'=>'club','issuer'=>'https://keycloak.test/realms/test'],
            'clubunio-registration-onboarding.origin'=>self::ORIGIN,'clubunio-registration-onboarding.client'=>'club',
            'clubunio-keycloak-migration.client'=>'synthetic','clubunio-keycloak-migration.secret'=>'synthetic',
            'clubunio-domains.hosts'=>[],'clubunio-domains.central_hosts'=>['club.test'],
            'clubunio-languages.enabled'=>['de'=>'Deutsch','en'=>'English'],
            'clubunio-message-delivery.enabled'=>false]);
        DB::purge('clubunio'); $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants(id integer PRIMARY KEY,name text,slug text)',
            'accounts(id integer PRIMARY KEY AUTOINCREMENT,username text UNIQUE,display_name text,password text,active integer,api_only integer,created_at text,updated_at text)',
            'tenant_accounts(id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,account_id integer,role text,portal_enabled integer)',
            'keycloak_account_links(issuer text,subject text,account_id integer,UNIQUE(issuer,subject))',
            'object_changes(tenant_id integer,actor_id integer,object_type text,object_id integer,after_value text)',
            "mobile_identity_challenges(id text PRIMARY KEY,tenant_id integer,purpose text,request_key text,request_fingerprint text,email_hash text,secret_hash text,account_id integer,state text,delivery_state text,payload_encrypted text,delivery_encrypted text,expires_at text,completed_at text,UNIQUE(tenant_id,purpose,request_key))",
        ] as $sql) $this->db->statement('CREATE TABLE clubora.'.$sql);
        $this->db->table('clubora.tenants')->insert(['id'=>1,'name'=>'Synthetic','slug'=>'synthetic']);
        $this->tenant = Tenant::findOrFail(1); Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }
    private function request(array $changes = []): Request
    {
        $r = Request::create(self::ORIGIN.'/mobile/v1/public/identity/clubs/1/register','POST',array_replace([
            'email'=>'new@example.invalid','first_name'=>'Ana','last_name'=>'Test','password'=>self::PASSWORD,
            'request_key'=>'22345678-1234-4234-8234-123456789abc'], $changes));
        $r->attributes->set('mobile.public.origin',self::ORIGIN); $r->attributes->set('mobile.public.tenant',$this->tenant);
        $r->headers->set('Accept-Language',app()->getLocale());
        return $r;
    }
    private function provider(int $create = 201, int $mail = 204): void
    {
        Http::fake([
            'https://keycloak.test/realms/test/protocol/openid-connect/token'=>Http::response(['access_token'=>'synthetic']),
            self::USERS.'?*'=>Http::response([]),
            self::USERS=>Http::response(null,$create,['Location'=>self::USERS.'/'.self::SUBJECT]),
            self::USERS.'/'.self::SUBJECT=>Http::response(['id'=>self::SUBJECT,'email'=>'new@example.invalid','enabled'=>true,'emailVerified'=>false]),
            self::USERS.'/'.self::SUBJECT.'/send-verify-email?*'=>Http::response(null,$mail),
        ]);
    }
    private function register(array $changes = []): array { return app(MobileKeycloakRegistration::class)->register($this->request($changes)); }
    private function row(): object { return $this->db->table('clubora.mobile_identity_challenges')->first(); }

    public function test_app_registration_creates_only_keycloak_password_and_inactive_backend_review_account(): void
    {
        $this->provider(); $this->assertTrue($this->register()['accepted']);
        $a = Account::sole(); $this->assertFalse($a->active); $this->assertFalse($a->api_only);
        $this->assertFalse(Hash::check(self::PASSWORD,$a->password));
        $membership = $this->db->table('clubora.tenant_accounts')->sole();
        $this->assertSame('member',$membership->role); $this->assertSame(0,$membership->portal_enabled);
        $this->assertSame(self::SUBJECT,$this->db->table('clubora.keycloak_account_links')->value('subject'));
        $this->assertSame('completed',$this->row()->state); $this->assertSame('sent',$this->row()->delivery_state);
        $this->assertNull($this->row()->payload_encrypted); $this->assertNull($this->row()->delivery_encrypted);
        Http::assertSent(fn ($r) => $r->method()==='POST' && $r->url()===self::USERS
            && $r['credentials']===[['type'=>'password','value'=>self::PASSWORD,'temporary'=>false]]
            && $r['requiredActions']===['VERIFY_EMAIL'] && !isset($r['realmRoles']) && $r['emailVerified']===false);
        Http::assertSent(function ($r) {
            if (!str_contains($r->url(),'/send-verify-email?')) return false;
            parse_str(parse_url($r->url(),PHP_URL_QUERY),$query);
            $return = Request::create($query['redirect_uri'] ?? 'https://invalid.test');
            return $query['client_id']==='club' && $return->getSchemeAndHttpHost()===self::ORIGIN
                && $return->getPathInfo()==='/vereinslogin/oidc/callback'
                && $return->query->count()===0;
        });
        $this->assertSame(1,$this->db->table('clubora.object_changes')->count());
    }

    public function test_known_member_registration_waits_only_for_verified_identity_before_automatic_activation(): void
    {
        config(['clubunio-verein-oidc.automatic_identity_tenant_ids'=>[1],'clubunio-representatives.enabled'=>false]);
        $this->db->statement('CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,email text,birth_date text,mother_email text,mother_name text,father_email text,father_name text,status_id integer,exit_date text,archived_at text)');
        $this->db->statement('CREATE TABLE clubora.member_statuses(id integer,tenant_id integer,ends_membership integer)');
        $this->db->table('clubora.members')->insert(['id'=>1,'tenant_id'=>1,'first_name'=>'Ana','last_name'=>'Test','email'=>'new@example.invalid']);
        $this->provider();$result=$this->register();$this->assertTrue($result['accepted']);
        $this->assertSame(trans('identity_registration.automatic_accepted'),$result['message']);
        $this->assertFalse(Account::sole()->active);$this->assertSame(0,$this->db->table('clubora.tenant_accounts')->sole()->portal_enabled);
        $this->assertSame('completed',$this->row()->state);Http::assertSentCount(6);
    }

    public function test_bound_app_uses_its_own_verification_callback(): void
    {
        $origin = 'https://branded.test';
        config([
            'clubunio-mobile.public_identity.origins'=>[self::ORIGIN, $origin],
            'clubunio-registration-onboarding.app_return_domains'=>[$origin=>'branded-app'],
            'clubunio-verein-oidc.domains'=>[$origin=>['client'=>'branded','secret'=>'synthetic',
                'tenant'=>'synthetic']],
        ]);
        $domains = \Mockery::mock(\App\ClubUnio\Services\TenantDomainService::class);
        $domains->shouldReceive('resolve')->andReturn($this->tenant);
        $this->app->instance(\App\ClubUnio\Services\TenantDomainService::class, $domains);
        $this->provider();
        $request = Request::create($origin.'/api/mobile/v1/public/identity/clubs/1/register', 'POST', $this->request()->all());
        $request->attributes->set('mobile.public.origin', $origin);
        $request->attributes->set('mobile.public.tenant', $this->tenant);
        $this->assertTrue(app(MobileKeycloakRegistration::class)->register($request)['accepted']);
        $this->assertSame('sent', $this->row()->delivery_state);
        Http::assertSent(function ($request) use ($origin) {
            if (!str_contains($request->url(), '/send-verify-email?')) return false;
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            return $query['client_id'] === 'branded' && $query['redirect_uri'] === $origin.'/vereinslogin/oidc/callback';
        });
    }

    public function test_same_request_is_not_replayed_and_different_payload_conflicts(): void
    {
        $this->provider(); $this->register(); $this->register();
        $this->assertSame(1,Account::count()); Http::assertSentCount(6);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->register(['last_name'=>'Changed']);
    }

    public function test_existing_local_account_is_never_changed_or_sent_a_message(): void
    {
        $this->db->table('clubora.accounts')->insert(['username'=>'new@example.invalid','active'=>0,'password'=>'original']);
        $this->register(); $this->assertSame('original',Account::sole()->password); Http::assertNothingSent();
        $this->assertSame(0,$this->db->table('clubora.mobile_identity_challenges')->count());
    }

    public function test_existing_remote_identity_is_never_adopted_reset_or_linked(): void
    {
        $this->provider(409); $this->register();
        $this->assertSame(0,Account::count()); $this->assertSame('invalidated',$this->row()->state);
        $this->assertSame(0,$this->db->table('clubora.keycloak_account_links')->count()); Http::assertSentCount(3);
    }

    public function test_ambiguous_creation_retains_claim_without_password_and_is_not_retried(): void
    {
        $this->provider(500); $this->register(); $this->register();
        $this->assertSame('attention',$this->row()->delivery_state); $this->assertSame(0,Account::count());
        $payload = Crypt::decryptString($this->row()->payload_encrypted);
        $this->assertStringNotContainsString(self::PASSWORD,$payload); $this->assertStringNotContainsString('password_hash',$payload);
        Http::assertSentCount(3);
    }

    public function test_mail_failure_keeps_exact_subject_and_inactive_account_without_replay(): void
    {
        $this->provider(201,500); $this->register(); $this->register();
        $this->assertSame('attention',$this->row()->delivery_state); $this->assertFalse(Account::sole()->active);
        $payload = json_decode(Crypt::decryptString($this->row()->payload_encrypted),true);
        $this->assertSame(self::SUBJECT,$payload['subject']); $this->assertArrayNotHasKey('password',$payload);
        Http::assertSentCount(6);
    }

    public function test_only_user_requested_authentication_mail_is_available_legacy_reset_and_enrollment_stay_closed(): void
    {
        $policy = app(MobilePublicIdentityPolicy::class);
        $this->assertTrue($policy->enabled($this->tenant,'registration'));
        $this->assertFalse($policy->enabled($this->tenant,'password_reset'));
        $this->assertFalse($policy->enabled($this->tenant,'email_enrollment'));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(KeycloakMigrationGateway::class)->verifyAppAccount('not-a-real-claim');
    }

    public function test_enabling_account_registration_does_not_open_other_public_surfaces_for_the_new_tenant(): void
    {
        config(['clubunio-mobile.public_identity.registration_only_tenant_slugs'=>['synthetic'],
            'clubunio-mobile.public_identity.membership_enabled'=>true]);
        $policy=app(MobilePublicIdentityPolicy::class);
        $this->assertTrue($policy->enabled($this->tenant,'registration'));
        $this->assertFalse($policy->enabled($this->tenant,'membership'));
        $this->assertFalse($policy->enabled($this->tenant,'password_reset'));
    }

    public function test_registration_switch_off_prevents_every_side_effect(): void
    {
        config(['clubunio-mobile.public_identity.keycloak_registration_enabled'=>false]);
        try { $this->register(); $this->fail('Closed registration accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(503,$e->getStatusCode()); }
        Http::assertNothingSent(); $this->assertSame(0,Account::count());
    }

    public function test_tenant_scope_and_extra_role_parameters_are_rejected_before_provider_calls(): void
    {
        try { $this->register(['role'=>'admin']); $this->fail('Extra role accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422,$e->getStatusCode()); }
        config(['clubunio-mobile.public_identity.tenant_slugs'=>[]]);
        try { $this->register(); $this->fail('Other tenant accepted'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->assertTrue(true); }
        Http::assertNothingSent();
    }

    public function test_byte_limit_and_whitespace_names_are_rejected(): void
    {
        foreach ([['password'=>str_repeat('ü',40)],['first_name'=>'  ']] as $changes) {
            try { $this->register($changes); $this->fail('Invalid request accepted'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422,$e->getStatusCode()); }
            catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('first_name',$e->errors()); }
        }
        Http::assertNothingSent();
    }

    public function test_german_and_english_acknowledgements_are_translated_without_identity_disclosure(): void
    {
        $catalogues = [];
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale); $this->provider(); $r=$this->register(['request_key'=>(string) \Illuminate\Support\Str::uuid()]);
            $this->assertStringNotContainsString('new@example.invalid',$r['message']);
            $this->assertNotSame('identity_registration.accepted',$r['message']); $catalogues[]=$r['message'];
        }
        $this->assertNotSame($catalogues[0],$catalogues[1]);
    }
}
