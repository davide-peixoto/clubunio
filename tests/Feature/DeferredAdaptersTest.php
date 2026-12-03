<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Invoice, Member, Registration, Tenant};
use App\ClubUnio\Mobile\{MobileAccess, MobileInvoiceController, MobileMemberData, MobilePublicIntake, MobilePublicIdentityPolicy, MobileReadContext, MobileSeasonScope, MobileIdentityChallenges};
use App\ClubUnio\Services\{InvoiceAccessService, MemberAccessService, MemberBillingRecipientService, ModulePermissionService, RegistrationDataService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

// Opt-in only: normal suites skip these tests and never load DEV variants over main classes.
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class DeferredAdaptersTest extends TestCase
{
    private Tenant $tenant;
    private Account $actor;
    private array $rights = ['view' => [1,2], 'billing' => [2], 'update' => [], 'documents' => []];
    private array $calls = [];
    private bool $canonical = true;
    private bool $publicAllowed = true;
    private bool $fixtureReady = false;

    protected function setUp(): void
    {
        $root = getenv('CLUBUNIO_DEFERRED_ADAPTER_ROOT');
        if (! is_string($root) || $root === '') {
            parent::setUp();
            $this->markTestSkipped('Set CLUBUNIO_DEFERRED_ADAPTER_ROOT to the reviewed staging bundle.');
        }
        $manifest = json_decode(file_get_contents(__DIR__.'/../../deploy/patches/representative-billing-dev/chosen-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($manifest['files'] as $entry) {
            $path = $root.'/after/'.$entry['path'];
            if (! is_file($path) || hash_file('sha256', $path) !== $entry['after_sha256']) {
                throw new \RuntimeException('Reviewed adapter missing or changed: '.$entry['path']);
            }
            require_once $path;
        }
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [4],
            'clubunio-mobile.native_documents_enabled' => true]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement("ATTACH DATABASE ':memory:' AS clubunio");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,active integer,api_only integer,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,birth_date text,archived_at text,billing_recipient_id integer,created_at text,updated_at text);
CREATE TABLE clubora.invoices(id integer primary key,tenant_id integer,member_id integer,legacy_id integer,season_id integer,bexio_invoice_id text);
CREATE TABLE clubora.seasons(id integer primary key,tenant_id integer,ends_on text);
CREATE TABLE clubora.bexio_invoice_imports(invoice_id integer,tenant_id integer);
CREATE TABLE clubora.registrations(id integer primary key,tenant_id integer,email text,first_name text,last_name text,created_at text,updated_at text);
CREATE TABLE clubunio.members(id integer primary key,tenant_id integer,first_name text,last_name text,birth_date text,archived_at text,billing_recipient_id integer);
CREATE TABLE clubunio.countries(id integer primary key,tenant_id integer,name text,code text,iso3 text,active integer);
CREATE TABLE clubunio.genders(id integer primary key,tenant_id integer,name text,code text,active integer);
CREATE TABLE clubunio.billing_recipients(id integer primary key,tenant_id integer,name text,code text,email_field text,active integer);
CREATE TABLE clubora.representative_relation_types(id integer primary key,tenant_id integer,name_de text,name_en text,active integer);
CREATE TABLE clubunio.mobile_public_intake_commands(tenant_id integer,request_key text,payload_sha256 text,registration_id integer,pending_attachments integer,scan_evidence_encrypted text);
CREATE TABLE clubora.document_uploads(tenant_id integer,kind text,object_id integer,public_request_id text,state text);
SQL);
        $this->tenant = (new Tenant)->forceFill(['id' => 4, 'slug' => 'fixture', 'name' => 'Fixture']);
        $this->tenant->save();
        $this->actor = (new Account)->forceFill(['id' => 1, 'username' => 'fixture@example.invalid', 'active' => true, 'api_only' => false]);
        $this->actor->save();
        $db->table('clubora.tenant_accounts')->insert(['tenant_id'=>4,'account_id'=>1,'role'=>'office','portal_enabled'=>true]);
        foreach ([1,2] as $id) {
            $row = ['id'=>$id,'tenant_id'=>4,'first_name'=>'Child','last_name'=>'Fixture','birth_date'=>'2018-01-01'];
            $db->table('clubora.members')->insert($row);
            $db->table('clubunio.members')->insert($row);
            $db->table('clubora.invoices')->insert(['id'=>$id,'tenant_id'=>4,'member_id'=>$id]);
        }
        foreach (['countries','genders','billing_recipients'] as $table) $db->table('clubunio.'.$table)
            ->insert(['id'=>1,'tenant_id'=>4,'name'=>'Fixture','code'=>'CH','active'=>true]);
        $access = $this->mock(MemberAccessService::class);
        $access->shouldReceive('canEnter')->andReturnTrue();
        $access->shouldReceive('membership')->andReturnUsing(fn ($actor) => (object) ['role'=>$actor->id === 9 ? 'admin' : 'office']);
        $access->shouldReceive('represented')->andReturnUsing(function ($actor,$tenant,$ownOnly=false,$right='legacy') {
            $this->calls[] = $right;
            return (new Member)->setTable('clubunio.members')->newQuery()->withoutGlobalScopes()->where('tenant_id',$tenant->id)
                ->whereIn('id', $this->rights[$right] ?? []);
        });
        $access->shouldReceive('visibleMembers')->andReturnUsing(function ($actor,$tenant,$right='legacy') {
            $this->calls[] = $right;
            return (new Member)->setTable('clubunio.members')->newQuery()->withoutGlobalScopes()->where('tenant_id',$tenant->id)->whereIn('id',$this->rights[$right] ?? []);
        });
        // Deliberately grant broad invoice permission. The DEV adapter must still require admin.
        $this->app->instance(ModulePermissionService::class,new class {
            public function allows($a,$t,$module,$action): bool { return $module === 'invoices' && $action === 'view'; }
        });
        $this->mock(InvoiceAccessService::class)->shouldReceive('visible')->andReturnUsing(fn ($a,$t) => Invoice::withoutGlobalScopes()->where('tenant_id',$t->id));
        $this->app->instance(MobileReadContext::class, new class { public function freshActor($actor) { return $actor->fresh(); } });
        $this->app->instance(MobileSeasonScope::class, new class { public function invoices($query,$tenant,$history=false) { return $query; } });
        $billing = $this->mock(MemberBillingRecipientService::class);
        $billing->shouldReceive('enabled')->andReturnUsing(fn () => $this->canonical);
        $billing->shouldReceive('version')->andReturn(str_repeat('a',64));
        $billing->shouldReceive('selection')->andReturn('representative:10');
        $billing->shouldReceive('options')->andReturn(['representative:10'=>'Explicit fixture nominee']);
        $this->app->instance(MobilePublicIdentityPolicy::class, new class(fn () => $this->publicAllowed) {
            public function __construct(private $allowed) {}
            public function authorize($tenant,$surface): void { abort_unless(($this->allowed)(),503); }
            public function membershipAccount($tenant): bool { return true; }
        });
        Http::preventStrayRequests(); Mail::fake();
        $this->fixtureReady = true;
    }

    protected function tearDown(): void
    {
        if (! $this->fixtureReady) { parent::tearDown(); return; }
        Http::assertNothingSent(); Mail::assertNothingSent();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function denied(callable $call, int $code): void
    {
        try { $call(); $this->fail('Authorization unexpectedly succeeded'); }
        catch (HttpExceptionInterface $error) { $this->assertSame($code,$error->getStatusCode()); }
    }

    public function test_invoice_listing_keeps_dev_admin_gate_and_requests_billing_scope(): void
    {
        $this->assertSame([2], app(MobileInvoiceController::class)->query($this->actor,$this->tenant)->pluck('id')->all());
        $this->assertSame(['billing'],$this->calls);
    }

    public function test_admin_still_sees_both_invoices_without_personal_grant(): void
    {
        $admin = clone $this->actor; $admin->id = 9;
        $admin->exists = false; $admin->save();
        $this->assertSame([1,2],app(MobileInvoiceController::class)->query($admin,$this->tenant)->orderBy('id')->pluck('id')->all());
        $this->assertSame([],$this->calls);
    }

    public function test_single_invoice_cannot_use_view_or_broad_module_permission_as_billing(): void
    {
        $this->assertSame(2,app(MobileAccess::class)->invoice($this->actor,$this->tenant,2)->id);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(MobileAccess::class)->invoice($this->actor,$this->tenant,1);
    }

    public function test_dossier_capabilities_do_not_inherit_view_rights_or_invoice_module_permission(): void
    {
        $request = Request::create('/fixture','GET',server:['HTTP_X_CLUBUNIO_MOBILE_FEATURES'=>'member-documents-v1']);
        $this->app->instance('request',$request);
        $dto = app(MobileMemberData::class)->details($this->actor,$this->tenant,1);
        $this->assertFalse($dto['CanEdit']);
        $this->assertFalse($dto['CanReadDocuments']);
        $this->assertFalse($dto['CanReadInvoices']);
        $this->assertSame('Explicit fixture nominee',$dto['RechnungAnText']);
        $this->assertNotContains('RechnungAn',$dto['EditableFields']);
        foreach (['view','update','documents','billing'] as $right) $this->assertContains($right,$this->calls);
    }

    public function test_dossier_invoice_list_cannot_bypass_dev_admin_gate(): void
    {
        $this->denied(fn () => app(MobileMemberData::class)->invoices(Request::create('/fixture'),$this->actor,$this->tenant,1),403);
    }

    public function test_api_only_account_is_rejected_at_unchanged_entry_guard(): void
    {
        $this->actor->forceFill(['api_only'=>true])->save();
        $this->denied(fn () => app(MobileAccess::class)->enter($this->actor,$this->tenant),403);
    }

    private function publicRequest(array $values, ?string $password=null): Request
    {
        $service = app(MobilePublicIntake::class);
        $request = Request::create('https://fixture.example.invalid/membership','POST');
        $request->attributes->set('mobile.public.origin','https://fixture.example.invalid');
        $request->attributes->set('mobile.public.tenant',$this->tenant);
        $request->attributes->set('fixture.aad','preserved-context');
        $request->headers->set('X-Fixture-Identity','preserved-header');
        $options = $service->options($request,$this->tenant);
        $claim = json_decode(Crypt::decryptString($options['claim']),true);
        $claim['at'] = time()-10;
        $request->replace(['claim'=>Crypt::encryptString(json_encode($claim)),'consent'=>'1','values'=>$values]
            + ($password !== null ? ['account_password'=>$password] : []));
        return $request;
    }

    public function test_public_disabled_policy_still_rejects_before_any_intake(): void
    {
        $this->publicAllowed = false;
        $this->denied(fn () => app(MobilePublicIntake::class)->options(Request::create('/fixture'),$this->tenant),503);
    }

    public function test_disabled_representatives_reject_nested_contacts(): void
    {
        config(['clubunio-representatives.enabled'=>false]); $this->canonical=false;
        $request = $this->publicRequest(['Representatives'=>[]]);
        $this->denied(fn () => app(MobilePublicIntake::class)->submit($request,$this->tenant),422);
    }

    public function test_canonical_password_request_needs_independent_email_before_any_writes(): void
    {
        $request = $this->publicRequest(['Representatives'=>[],'billing_recipient_key'=>'representative:dd6a39a8-579b-4b07-973e-130ee6e44330'],'Fixture-password-123');
        $this->mock(RegistrationDataService::class)->shouldNotReceive('submitPublic');
        try { app(MobilePublicIntake::class)->submit($request,$this->tenant); $this->fail('Delivery address could become login'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('Email',$error->errors()); }
        $this->assertSame(0,DB::connection('clubunio')->table('clubunio.mobile_public_intake_commands')->count());
    }

    public function test_public_identity_retains_dev_context_and_never_uses_nominee_as_login(): void
    {
        $request = $this->publicRequest(['Email'=>'applicant@example.invalid','Representatives'=>[],
            'billing_recipient_key'=>'self'],'Fixture-password-123');
        $this->mock(RegistrationDataService::class)->shouldReceive('submitPublic')->once()->andReturnUsing(function () {
            $row = (new Registration)->forceFill(['tenant_id'=>4,'email'=>'applicant@example.invalid','first_name'=>'Applicant','last_name'=>'Fixture']);
            $row->save(); return $row;
        });
        $captured = [];
        $this->app->instance(MobileIdentityChallenges::class,new class($captured) {
            public function __construct(private array &$captured) {}
            public function request(Request $request,$flow,$registration): void { $this->captured=[$request,$flow,$registration]; }
        });
        $result = app(MobilePublicIntake::class)->submit($request,$this->tenant);
        $this->assertTrue($result['Submitted']);
        $identity=$captured[0];
        $this->assertSame('preserved-context',$identity->attributes->get('fixture.aad'));
        $this->assertSame('preserved-header',$identity->header('X-Fixture-Identity'));
        $this->assertSame($this->tenant,$identity->attributes->get('mobile.public.tenant'));
        $this->assertSame('https://fixture.example.invalid',$identity->attributes->get('mobile.public.origin'));
        $this->assertSame('applicant@example.invalid',$identity->input('email'));
        $this->assertNull($identity->input('values'));
        $this->assertSame([], $identity->allFiles());
        $this->assertSame('register',$captured[1]);
    }
}
