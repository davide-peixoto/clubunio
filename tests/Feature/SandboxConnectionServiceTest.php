<?php
namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\Sandbox\{SandboxConnectionService, SandboxTransportException};
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\{DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SandboxConnectionServiceTest extends TestCase
{
    protected function setUp(): void {
        parent::setUp(); config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-integration-platform.enabled'=>true,'clubunio-integration-platform.development'=>true,
            'clubunio-payment-sandbox.enabled'=>true,'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false,'app.key'=>'base64:'.base64_encode(str_repeat('a',32))]);
        DB::purge('clubunio');Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora; CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club');INSERT INTO clubora.platform_admins VALUES(1,1);INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');");
        foreach(['2026_12_06_010000_integration_platform.php','2026_12_06_010010_integration_payment_attempts.php','2026_12_07_010000_payment_event_foundation.php']as$file)(require database_path('clubunio/'.$file))->up();
        \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
    }
    protected function tearDown():void {DB::purge('clubunio');parent::tearDown();}
    private function input(array $extra=[]):array{return array_replace(['provider'=>'stripe','status'=>'ready','revision'=>0,'reason'=>'Configure sandbox connection','credentials'=>['api_key'=>'sk_test_fixture123456','account_id'=>'acct_fixture123','webhook_secret'=>'whsec_fixture123456']],$extra);}
    private function fakeStripe(?callable $during=null):void {Http::fake(function($r)use($during){$this->assertSame(0,DB::connection('clubunio')->transactionLevel(),'Provider HTTP must occur before locks');if($during)$during($r);return str_ends_with($r->url(),'/account')?Http::response(['id'=>'acct_fixture123']):Http::response(['livemode'=>false]);});}
    public function test_ready_configuration_encrypts_credentials_binds_account_and_exposes_only_safe_projection():void {
        $this->fakeStripe();$row=app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input());
        $this->assertSame('sandbox',$row->mode);$this->assertSame(1,$row->revision);
        $raw=DB::connection('clubunio')->table('clubora.integration_connections')->value('credentials');$this->assertStringNotContainsString('sk_test_',$raw);
        $this->assertSame('acct_fixture123',DB::connection('clubunio')->table('clubora.integration_payment_accounts')->value('external_account_id'));
        $safe=app(SandboxConnectionService::class)->configuration(10);$this->assertTrue($safe['stripe']['has_webhook_secret']);$this->assertSame('acct_fixture123',$safe['stripe']['external_account_id']);$this->assertStringNotContainsString('fixture123456',json_encode($safe));
        $audit=DB::connection('clubunio')->table('clubora.platform_changes')->value('details');$this->assertStringNotContainsString('sk_test_',$audit);$this->assertStringNotContainsString('whsec_',$audit);
        $this->assertFalse(app(SandboxConnectionService::class)->configuration(20)['stripe']['configured']);
    }
    public function test_blank_fields_preserve_webhook_secret_and_disable_without_provider_http():void {
        $this->fakeStripe();$service=app(SandboxConnectionService::class);$actor=Account::findOrFail(1);$service->save($actor,10,$this->input());
        Http::fake();$row=$service->save($actor,10,$this->input(['status'=>'disabled','revision'=>1,'credentials'=>['api_key'=>'','webhook_secret'=>'']]));
        Http::assertNothingSent();$this->assertSame('whsec_fixture123456',$row->credentials['webhook_secret']);$this->assertSame('disabled',$row->status);$this->assertSame(2,$row->revision);
    }
    public function test_account_binding_cannot_change_even_with_valid_different_credentials():void {
        $this->fakeStripe();$service=app(SandboxConnectionService::class);$service->save(Account::findOrFail(1),10,$this->input());
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        Http::fake(['*/account'=>Http::response(['id'=>'acct_changed123']),'*/balance'=>Http::response(['livemode'=>false])]);
        try{$service->save(Account::findOrFail(1),10,$this->input(['revision'=>1,'credentials'=>['account_id'=>'acct_changed123']]));$this->fail();}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $this->assertSame(1,IntegrationConnection::first()->revision);$this->assertSame('acct_fixture123',IntegrationConnection::first()->credentials['account_id']);
    }
    public function test_revision_changed_during_http_is_rejected_without_credential_update():void {
        $changed=false;$this->fakeStripe(function()use(&$changed){if(!$changed){$changed=true;$row=new IntegrationConnection;$row->forceFill(['tenant_id'=>10,'provider'=>'stripe','mode'=>'sandbox','status'=>'disabled','revision'=>1,'updated_by'=>1])->save();}});
        try{app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input());$this->fail();}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $this->assertNull(IntegrationConnection::first()->credentials);$this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_changes')->count());
    }
    public function test_revoked_platform_admin_during_http_cannot_save():void {
        $this->fakeStripe(fn()=>DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]));
        try{app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input());$this->fail();}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame(0,IntegrationConnection::count());
    }
    public function test_non_platform_admin_rejected_before_provider_request():void {
        Http::fake();try{app(SandboxConnectionService::class)->save(Account::findOrFail(2),10,$this->input());$this->fail();}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}Http::assertNothingSent();
    }
    public function test_payrexx_and_live_modes_are_rejected():void {
        foreach([['provider'=>'payrexx'],['mode'=>'live']]as$extra){try{app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input($extra));$this->fail();}catch(\Illuminate\Validation\ValidationException $e){$this->assertNotEmpty($e->errors());}}Http::assertNothingSent();
    }
    public function test_wrong_account_verification_never_persists_credentials():void {
        Http::fake(['*/account'=>Http::response(['id'=>'acct_wrong123']),'*/balance'=>Http::response(['livemode'=>false])]);
        try{app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input());$this->fail();}catch(SandboxTransportException $e){$this->assertSame('sandbox_account_mismatch',$e->errorCode());}$this->assertSame(0,IntegrationConnection::count());
    }
    public function test_same_merchant_cannot_bind_to_second_tenant_and_rollback_is_atomic():void {
        $this->fakeStripe();$service=app(SandboxConnectionService::class);$service->save(Account::findOrFail(1),10,$this->input());
        try{$service->save(Account::findOrFail(1),20,$this->input());$this->fail();}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $this->assertSame(1,IntegrationConnection::count());$this->assertSame(1,DB::connection('clubunio')->table('clubora.platform_changes')->count());
    }
    public function test_ready_requires_signing_secret_but_disabled_empty_draft_is_allowed():void {
        $service=app(SandboxConnectionService::class);$actor=Account::findOrFail(1);
        $row=$service->save($actor,10,$this->input(['status'=>'disabled','credentials'=>[]]));$this->assertSame('disabled',$row->status);Http::assertNothingSent();
        try{$service->save($actor,10,$this->input(['revision'=>1,'credentials'=>['api_key'=>'sk_test_fixture123456','account_id'=>'acct_fixture123']]));$this->fail();}catch(HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        Http::assertNothingSent();
    }

    public function test_controller_validation_does_not_flash_nested_credentials():void {
        $this->actingAs(Account::findOrFail(1),'clubunio')->post('/platform/tenants/10/integrations/sandbox',$this->input(['provider'=>'payrexx']))
            ->assertRedirect(route('clubunio.platform.integrations',10))->assertSessionHasErrors('provider')
            ->assertSessionMissing('_old_input.credentials');
        Http::assertNothingSent();
    }
    public function test_controller_provider_failure_is_safe_and_does_not_flash_credentials():void {
        Http::fake(['*/account'=>Http::response(['id'=>'acct_wrong123']),'*/balance'=>Http::response(['livemode'=>false])]);
        $this->actingAs(Account::findOrFail(1),'clubunio')->post('/platform/tenants/10/integrations/sandbox',$this->input())
            ->assertRedirect(route('clubunio.platform.integrations',10))->assertSessionHasErrors('sandbox')->assertSessionMissing('_old_input.credentials');
        $this->assertStringNotContainsString('sk_test_',json_encode(session()->all()));
    }
    public function test_platform_page_renders_separate_sandbox_forms_and_masks_all_stored_secrets():void {
        $this->fakeStripe();app(SandboxConnectionService::class)->save(Account::findOrFail(1),10,$this->input());
        $this->actingAs(Account::findOrFail(1),'clubunio')->get('/platform/tenants/10/integrations')
            ->assertOk()->assertSee('credentials[api_key]',false)->assertSee('credentials[webhook_secret]',false)
            ->assertSee('acct_fixture123')->assertDontSee('sk_test_fixture123456')->assertDontSee('whsec_fixture123456');
    }

}
