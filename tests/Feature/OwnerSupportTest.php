<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{AccountAdministrationService, ActiveTenant, BexioConnectionService, MemberAccessService, ModulePermissionService, OwnerSupport};
use Illuminate\Support\Facades\{Auth, DB, Http, Route};
use Tests\TestCase;

class OwnerSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'clubunio-security.enabled' => false,
            'clubunio-verein-oidc.enabled' => false, 'clubunio-verein-oidc.only' => false,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-platform-oidc.legacy_allowed' => true,
            'clubunio-domains.hosts' => [],
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer PRIMARY KEY, username text, display_name text, password text, active boolean, api_only boolean, preferred_locale text);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY, slug text, name text);
CREATE TABLE clubora.platform_admins(account_id integer, active boolean);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY AUTOINCREMENT, actor_id integer, tenant_id integer, action text, details text);
CREATE TABLE clubora.tenant_accounts(id integer PRIMARY KEY, tenant_id integer, account_id integer, role text, portal_enabled boolean);
CREATE TABLE clubora.account_security(account_id integer, session_version integer);
CREATE TABLE clubora.owner_support_sessions(id text PRIMARY KEY, actor_id integer, tenant_id integer, target_id integer, reason text, auth_guard text, created_at text DEFAULT CURRENT_TIMESTAMP, ended_at text);
INSERT INTO clubora.accounts VALUES(1,'owner@example.test','Synthetic Owner','unused',1,0,'en'),(2,'other@example.test','Synthetic Other','unused',1,0,'de');
INSERT INTO clubora.tenants VALUES(1,'synthetic-one','Synthetic One'),(2,'synthetic-two','Synthetic Two');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenant_accounts VALUES(1,2,1,'admin',1);
SQL);
        Route::middleware(['web', 'auth:clubunio', \Illuminate\Session\Middleware\AuthenticateSession::class])
            ->match(['GET', 'POST'], '/owner-fixture/work/{tenant?}', function () {
            $actor = request()->user('clubunio');
            $tenant = Tenant::findOrFail(1);
            $other = Tenant::findOrFail(2);
            $this->assertSame(1, (int) Auth::guard('clubunio')->id());
            $this->assertSame(1, (int) app(ActiveTenant::class)->resolve(request())->id);
            $this->assertTrue(app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'update'));
            $this->assertFalse(app(ModulePermissionService::class)->allows($actor, $other, 'members', 'update'));
            $this->assertFalse($actor->canAccessTenant($other));
            $this->assertTrue(app(AccountAdministrationService::class)->allowed($actor, $tenant));
            $this->assertTrue(BexioConnectionService::canManage($actor, $tenant));
            $this->assertSame('admin', app(MemberAccessService::class)->membership($actor, $tenant)->role);
            return response('<html><body>Support fixture</body></html>')->header('Content-Type', 'text/html');
        })->name('owner.fixture.work');
        Route::middleware(['web', 'auth:clubunio', \Illuminate\Session\Middleware\AuthenticateSession::class])
            ->get('/owner-fixture/view', function () {
                $actor = request()->user('clubunio');
                $this->assertSame(3, (int) $actor->id);
                $this->assertFalse(app(OwnerSupport::class)->active());
                $this->assertTrue(app(ModulePermissionService::class)->allows($actor, Tenant::findOrFail(1), 'members', 'view'));
                $this->assertFalse(app(ModulePermissionService::class)->allows($actor, Tenant::findOrFail(1), 'members', 'update'));
                $this->assertFalse(app(ModulePermissionService::class)->allows($actor, Tenant::findOrFail(2), 'members', 'view'));
                return response('<html><body>Read-only fixture</body></html>')->header('Content-Type', 'text/html');
            })->name('filament.clubunio.resources.members.index');
        Route::getRoutes()->refreshNameLookups();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
    }

    private function start()
    {
        return $this->post('/platform/tenants/1/support', ['reason' => 'Synthetic support investigation']);
    }

    public function test_support_retains_personal_actor_and_never_creates_memberships(): void
    {
        $this->start()->assertRedirect('/');
        $this->get('/owner-fixture/work')->assertOk()->assertSee('Synthetic One')->assertSee('Synthetic Owner')
            ->assertHeader('X-ClubUnio-Support', 'owner')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/owner-fixture/work')->assertOk();
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
        $events = DB::connection('clubunio')->table('clubora.platform_changes')->get();
        $this->assertTrue($events->every(fn ($event) => (int) $event->actor_id === 1 && (int) $event->tenant_id === 1));
        $this->assertSame(1, $events->where('action', 'support.start')->count());
        $this->assertFalse(app(OwnerSupport::class)->active());
    }

    public function test_menu_checks_reuse_only_the_current_get_proof(): void
    {
        Route::middleware('web')->get('/owner-fixture/menu', function () {
            $actor = request()->user('clubunio');
            $service = app(OwnerSupport::class);
            $db = DB::connection('clubunio');
            $db->enableQueryLog();
            $db->flushQueryLog();
            for ($i = 0; $i < 100; $i++) {
                $this->assertSame(1, (int) $service->tenant($actor)->id);
                $this->assertTrue($actor->canAccessTenant((new Tenant)->forceFill(['id' => 1])));
                $this->assertFalse($actor->canAccessTenant((new Tenant)->forceFill(['id' => 2])));
            }
            $this->assertCount(0, $db->getQueryLog());
            $db->disableQueryLog();
            return response('menu');
        });
        $this->start()->assertRedirect('/');
        $this->get('/owner-fixture/menu')->assertOk();
        $this->assertNull(request()->attributes->get(OwnerSupport::READ_SNAPSHOT));
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->get('/owner-fixture/menu')->assertForbidden();
    }

    public function test_no_fixed_duration_but_stop_removes_capability_and_rotates_context(): void
    {
        $this->start()->assertRedirect('/');
        $context = session('clubunio_context.1');
        $this->travel(5)->days();
        $this->get('/owner-fixture/work')->assertOk();
        $this->post('/platform/support/stop')->assertRedirect(route('clubunio.platform.index'));
        $this->assertNull(session(OwnerSupport::KEY));
        $this->assertNotNull(DB::connection('clubunio')->table('clubora.owner_support_sessions')->value('ended_at'));
        $this->assertNotSame($context, session('clubunio_context.1'));
        $this->assertFalse(app(OwnerSupport::class)->allows(Account::findOrFail(1), Tenant::findOrFail(1)));
    }

    public function test_revocation_is_effective_on_next_request(): void
    {
        $this->start()->assertRedirect('/');
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->get('/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));
        $this->assertNotNull(DB::connection('clubunio')->table('clubora.owner_support_sessions')->value('ended_at'));
    }

    public function test_cross_tenant_nested_and_spoofed_sessions_are_rejected(): void
    {
        $this->start()->assertRedirect('/');
        $this->get('/owner-fixture/work/synthetic-two')->assertForbidden();
        $this->start()->assertConflict();
        $this->actingAs(Account::findOrFail(2), 'clubunio')->get('/owner-fixture/work')->assertForbidden();
    }

    public function test_ordinary_club_admin_cannot_start_owner_support(): void
    {
        $this->actingAs(Account::findOrFail(2), 'clubunio');
        $this->start()->assertForbidden();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.owner_support_sessions')->count());
    }

    public function test_platform_mfa_session_supplies_request_only_identity_and_expiry_revokes_access(): void
    {
        config(['clubunio-platform-oidc.enabled' => true, 'clubunio-platform-oidc.legacy_allowed' => false,
            'clubunio-platform-oidc.origin' => 'https://localhost', 'clubunio-platform-oidc.mfa_acr' => 'synthetic-mfa',
            'clubunio-keycloak-backchannel.enabled' => false, 'clubunio-keycloak-backchannel.state_enforced' => false,
            'clubunio-role-mfa.enabled' => false]);
        $owner = Account::findOrFail(1);
        $this->actingAs(Account::findOrFail(2), 'clubunio');
        $this->actingAs($owner, 'platform');
        $proof = ['id' => 1, 'level' => 'synthetic-mfa', 'issued_at' => time(), 'auth_time' => time(),
            'stamp' => app(\App\ClubUnio\Services\AccountSecurity::class)->stamp($owner)];
        $this->withSession(['platform.oidc.expires' => time() + 600, 'platform.oidc.assurance' => $proof,
            'password_hash_clubunio' => 'independent-user-password-hash'])
            ->post('https://localhost/platform/tenants/1/support', ['reason' => 'Synthetic OIDC support investigation'])->assertRedirect('/');
        $this->get('https://localhost/owner-fixture/work')->assertOk();
        $this->assertSame(2, (int) Auth::guard('clubunio')->id());
        $this->assertSame('independent-user-password-hash', session('password_hash_clubunio'));
        $this->withSession(['platform.oidc.expires' => time() - 1])->get('https://localhost/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));
    }

    public function test_invalid_mfa_cannot_start_and_missing_login_cannot_reuse_support(): void
    {
        config(['clubunio-platform-oidc.enabled' => true, 'clubunio-platform-oidc.legacy_allowed' => false,
            'clubunio-platform-oidc.origin' => 'https://localhost', 'clubunio-platform-oidc.mfa_acr' => 'synthetic-mfa']);
        $this->actingAs(Account::findOrFail(1), 'platform');
        $this->withSession(['platform.oidc.expires' => time() + 600, 'platform.oidc.assurance' => []])
            ->post('https://localhost/platform/tenants/1/support', ['reason' => 'Synthetic OIDC support investigation'])->assertUnauthorized();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.owner_support_sessions')->count());
    }

    private function target(): void
    {
        DB::connection('clubunio')->table('clubora.accounts')->insert(['id' => 3, 'username' => 'target@example.test',
            'display_name' => 'Synthetic target', 'password' => 'target-password', 'active' => true, 'api_only' => false]);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert(['id' => 2, 'tenant_id' => 1, 'account_id' => 3, 'role' => 'office', 'portal_enabled' => true]);
    }

    public function test_owner_can_inspect_real_user_permissions_without_writes_or_admin_elevation(): void
    {
        $this->target();
        $this->post('/platform/tenants/1/support', ['reason' => 'Synthetic target permissions inspection', 'target_id' => 3])->assertRedirect('/');
        $this->get('/owner-fixture/view')->assertOk()->assertSee('Synthetic target')->assertSee('Read-only');
        $this->post('/owner-fixture/work')->assertForbidden();
        $this->get('/owner-fixture/work')->assertForbidden();
        $this->assertSame(1, (int) Auth::guard('clubunio')->id());
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'support.request')->count());
        $this->assertSame(2, DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'support.blocked')->count());
        $this->post('/platform/support/stop')->assertRedirect(route('clubunio.platform.index'));
    }

    public function test_user_view_rechecks_membership_and_never_accepts_foreign_targets(): void
    {
        $this->target();
        $this->post('/platform/tenants/2/support', ['reason' => 'Synthetic foreign target inspection', 'target_id' => 3])->assertForbidden();
        $this->post('/platform/tenants/1/support', ['reason' => 'Synthetic target permissions inspection', 'target_id' => 3])->assertRedirect('/');
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 3)->delete();
        $this->get('/owner-fixture/view')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));
        $this->assertNotNull(DB::connection('clubunio')->table('clubora.owner_support_sessions')->value('ended_at'));
    }

    public function test_real_member_service_writes_personal_owner_to_audit_without_membership(): void
    {
        config(['clubunio-representatives.enabled' => false, 'clubunio-bexio-contacts.enabled' => false]);
        $db = DB::connection('clubunio');
        $db->statement('PRAGMA foreign_keys=ON');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenant_audit_actors(tenant_id integer, account_id integer, PRIMARY KEY(tenant_id,account_id));
CREATE TRIGGER clubora.support_actor_fixture AFTER INSERT ON owner_support_sessions WHEN NEW.target_id IS NULL
 BEGIN INSERT OR IGNORE INTO tenant_audit_actors VALUES(NEW.tenant_id,NEW.actor_id); END;
CREATE TABLE clubora.object_changes(id integer PRIMARY KEY, tenant_id integer, actor_id integer, object_type text, object_id integer,
 before_value text, after_value text, FOREIGN KEY(tenant_id,actor_id) REFERENCES tenant_audit_actors(tenant_id,account_id));
CREATE TABLE clubora.member_statuses(id integer PRIMARY KEY, tenant_id integer, active boolean, restores_membership boolean, ends_membership boolean);
CREATE TABLE clubora.member_types(id integer PRIMARY KEY, tenant_id integer, active boolean);
CREATE TABLE clubora.countries(id integer PRIMARY KEY, tenant_id integer, active boolean);
CREATE TABLE clubora.genders(id integer PRIMARY KEY, tenant_id integer, active boolean);
CREATE TABLE clubora.billing_recipients(id integer PRIMARY KEY, tenant_id integer, active boolean, email_field text);
INSERT INTO clubora.member_statuses VALUES(1,1,1,1,0);
INSERT INTO clubora.member_types VALUES(1,1,1);
INSERT INTO clubora.billing_recipients VALUES(1,1,1,'email');
SQL);
        $fields = implode(',', array_map(fn ($field) => $field.' text', \App\ClubUnio\Services\MemberService::FIELDS));
        $db->statement('CREATE TABLE clubora.members(id integer PRIMARY KEY,tenant_id integer,member_number integer,'.$fields.',archived_at text,created_at text,updated_at text)');
        Route::middleware(['web', 'auth:clubunio'])->post('/owner-fixture/member', function () {
            $member = app(\App\ClubUnio\Services\MemberService::class)->create(request()->user('clubunio'), Tenant::findOrFail(1), [
                'first_name' => 'Synthetic', 'last_name' => 'Member', 'company' => null,
                'email' => 'synthetic@example.test', 'status_id' => 1, 'type_id' => 1, 'billing_recipient_id' => 1,
            ]);
            return response()->json(['id' => $member->id], 201);
        });
        $this->start()->assertRedirect('/');
        $this->post('/owner-fixture/member')->assertCreated();
        $audit = $db->table('clubora.object_changes')->sole();
        $this->assertSame(1, (int) $audit->actor_id);
        $this->assertSame(1, (int) $audit->tenant_id);
        $this->assertSame('members', $audit->object_type);
        $this->assertSame(0, $db->table('clubora.tenant_accounts')->where('tenant_id', 1)->where('account_id', 1)->count());
        $this->post('/platform/support/stop')->assertRedirect(route('clubunio.platform.index'));
        $this->assertSame(1, $db->table('clubora.tenant_audit_actors')->count());
        $this->assertFalse(Account::findOrFail(1)->canAccessTenant(Tenant::findOrFail(1)));
    }

    public function test_session_revocation_is_checked_again_inside_a_mutation(): void
    {
        Route::middleware(['web', 'auth:clubunio'])->post('/owner-fixture/revoke-during-request', function () {
            $support = app(OwnerSupport::class);
            $actor = request()->user('clubunio');
            $tenant = Tenant::findOrFail(1);
            $this->assertTrue($support->allows($actor, $tenant));
            $support->table()->where('id', $support->context()->id)->update(['ended_at' => now()]);
            $this->assertFalse($support->allows($actor, $tenant));
            $this->assertFalse(app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'create'));
            return response()->json(['revoked' => true]);
        });
        $this->start()->assertRedirect('/');
        $this->post('/owner-fixture/revoke-during-request')->assertOk();
    }

    public function test_origin_change_revokes_support_and_platform_logout_closes_session(): void
    {
        $this->start()->assertRedirect('/');
        $this->get('http://127.0.0.1/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));
        $this->start()->assertRedirect('/');
        $this->post('/platform/logout')->assertRedirect(route('clubunio.platform.login'));
        $this->assertNull(session(OwnerSupport::KEY));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.owner_support_sessions')->whereNull('ended_at')->count());
    }

    public function test_clubhouse_personal_ownership_and_queued_import_require_real_membership_rights(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.clubhouse_grants(tenant_id integer,account_id integer,active boolean,hours_write boolean,menus_write boolean,menus_publish boolean,requests_write boolean,requests_approve boolean)');
        $this->start()->assertRedirect('/');
        $row = $db->table('clubora.owner_support_sessions')->sole();
        request()->attributes->set(OwnerSupport::CONTEXT, $row);
        $actor = Account::findOrFail(1);
        $tenant = Tenant::findOrFail(1);
        $requests = app(\App\ClubUnio\Services\ClubhouseReservationAccess::class);
        $imports = app(\App\ClubUnio\Services\ClubhouseMenuImports::class);
        try {
            $capabilities = $requests->capabilities($actor, $tenant);
            $this->assertTrue($capabilities['request_manage']);
            $this->assertTrue($capabilities['request_approve']);
            $this->assertFalse($capabilities['request_create']);
            $this->assertFalse($imports->supportsQueuedStart($actor, $tenant));
            try {
                $imports->startImport($actor, $tenant, 999, 1, \Illuminate\Http\UploadedFile::fake()->create('synthetic.pdf', 1, 'application/pdf'));
                $this->fail('Unsupported background task should be denied before any file/provider processing');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
            // A real membership permits personal ownership, but alone does not
            // give the later worker the menu rights held only during support.
            $db->table('clubora.tenant_accounts')->insert(['id' => 2, 'tenant_id' => 1, 'account_id' => 1, 'role' => 'member', 'portal_enabled' => true]);
            $this->assertTrue($requests->capabilities($actor, $tenant)['request_create']);
            $this->assertFalse($imports->supportsQueuedStart($actor, $tenant));
            $snapshot = ['account' => 1, 'tenants' => collect([$tenant]), 'permissionCache' => []];
            request()->attributes->set(\App\ClubUnio\Services\BackofficeReadContext::class, $snapshot);
            $this->assertFalse($imports->supportsQueuedStart($actor, $tenant), 'A cached elevated page must not authorize the later worker');
            $this->assertSame($snapshot, request()->attributes->get(\App\ClubUnio\Services\BackofficeReadContext::class));
            request()->attributes->remove(\App\ClubUnio\Services\BackofficeReadContext::class);
            $db->table('clubora.clubhouse_grants')->insert(['tenant_id' => 1, 'account_id' => 1, 'active' => true, 'menus_write' => true]);
            $this->assertTrue($imports->supportsQueuedStart($actor, $tenant));
            $this->assertSame($row, request()->attributes->get(OwnerSupport::CONTEXT));
            $db->table('clubora.clubhouse_grants')->update(['active' => false]);
            $this->assertFalse($imports->supportsQueuedStart($actor, $tenant));
            $db->table('clubora.tenant_accounts')->where('id', 2)->update(['role' => 'admin']);
            $this->assertTrue($imports->supportsQueuedStart($actor, $tenant));
        } finally {
            request()->attributes->remove(OwnerSupport::CONTEXT);
        }
    }

    public function test_support_stamp_rejects_missing_state_and_fresh_password_or_session_revocation(): void
    {
        $this->start()->assertRedirect('/');
        $state = session(OwnerSupport::KEY);
        $this->assertIsString($state['account_stamp']);
        unset($state['account_stamp']);
        $this->withSession([OwnerSupport::KEY => $state])->get('/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));

        $this->start()->assertRedirect('/');
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['password' => 'changed-password-fixture']);
        $this->get('/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));

        $this->start()->assertRedirect('/');
        DB::connection('clubunio')->table('clubora.account_security')->insert(['account_id' => 1, 'session_version' => 2]);
        $this->get('/owner-fixture/work')->assertForbidden();
        $this->assertNull(session(OwnerSupport::KEY));
    }
}
