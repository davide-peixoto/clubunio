<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{PlatformSmtpDns,PlatformTenantSmtp,TenantMailSettings};
use Illuminate\Support\Facades\{Crypt,DB,Http,Route};
use Tests\TestCase;

final class PlatformTenantSmtpTest extends TestCase
{
    private Account $actor;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.platform_tenant_smtp(tenant_id integer PRIMARY KEY,revision integer,enabled boolean,encrypted_config text,actor_id integer,updated_at text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club admin');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');
SQL);
        $this->actor=Account::findOrFail(1);
        Route::middleware('web')->group(base_path('routes/clubunio-platform-smtp.php'));
        app('router')->getRoutes()->refreshNameLookups();
    }
    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }
    private function input(array $extra=[]): array
    {
        return $extra+['revision'=>0,'enabled'=>true,'host'=>'smtp.example.com','port'=>587,'username'=>'owner@example.com','from_address'=>'club@example.com','reason'=>'Synthetic SMTP configuration'];
    }
    public function test_encrypted_configuration_password_retention_and_tenant_separation(): void
    {
        $service=app(PlatformTenantSmtp::class);
        $service->save($this->actor,10,$this->input(),'Synthetic-smtp-secret');
        $raw=DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->value('encrypted_config');
        $this->assertStringNotContainsString('Synthetic-smtp-secret',$raw);
        $this->assertArrayNotHasKey('password',$service->metadata(10));
        $service->save($this->actor,10,$this->input(['revision'=>1]),'');
        $stored=json_decode(Crypt::decryptString(DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->value('encrypted_config')),true);
        $this->assertSame('Synthetic-smtp-secret',$stored['password']);
        $this->assertFalse($service->configured(20));
        $this->assertStringNotContainsString('Synthetic-smtp-secret',DB::connection('clubunio')->table('clubora.platform_changes')->value('details'));
    }
    public function test_private_mixed_dns_and_special_ranges_are_rejected(): void
    {
        foreach (['127.0.0.1','10.0.0.1','100.64.0.1','169.254.169.254','192.168.1.1','224.0.0.1','::1','::ffff:127.0.0.1','2001:db8::1'] as $ip) {
            $this->instance(PlatformSmtpDns::class,new class($ip) extends PlatformSmtpDns { public function __construct(private string $ip) {} public function addresses(string $host): array { return ['8.8.8.8',$this->ip]; } });
            try { app(PlatformTenantSmtp::class)->publicTarget('smtp.example.com'); $this->fail('Nonpublic address accepted: '.$ip); }
            catch (\RuntimeException $e) { $this->assertSame('SMTP_TARGET_REJECTED',$e->getMessage()); }
        }
    }
    public function test_transport_pins_ip_and_enforces_tls_peer_identity_without_sending(): void
    {
        $this->instance(PlatformSmtpDns::class,new class extends PlatformSmtpDns { public function addresses(string $host): array { return ['8.8.8.8']; } });
        $service=app(PlatformTenantSmtp::class);
        foreach ([587,465] as $port) {
            $service->save($this->actor,10,$this->input(['revision'=>$port===587?0:1,'port'=>$port]),'Synthetic-smtp-secret');
            $transport=app(TenantMailSettings::class)->mailer(10)->getSymfonyTransport();
            $this->assertSame('8.8.8.8',$transport->getStream()->getHost());
            $this->assertSame($port,$transport->getStream()->getPort());
            $ssl=$transport->getStream()->getStreamOptions()['ssl'];
            $this->assertTrue($ssl['verify_peer']);
            $this->assertTrue($ssl['verify_peer_name']);
            $this->assertSame('smtp.example.com',$ssl['peer_name']);
            $this->assertSame('club@example.com',app(TenantMailSettings::class)->fromAddress(10));
            $requireTls=new \ReflectionProperty($transport,'requireTls');
            $this->assertTrue($requireTls->getValue($transport));
        }
        Http::assertNothingSent();
    }
    public function test_http_validation_never_flashes_or_renders_password_and_rejects_unsafe_port(): void
    {
        $this->actingAs($this->actor,'clubunio')->post('/platform/tenants/10/smtp',$this->input(['port'=>25])+['password'=>'Synthetic-smtp-secret'])
            ->assertSessionHasErrors('port');
        $this->assertNull(session('_old_input.password'));
        $this->post('/platform/tenants/10/smtp',$this->input()+['password'=>'Synthetic-smtp-secret'])->assertRedirect();
        $this->get('/platform/tenants/10/smtp')->assertOk()->assertDontSee('Synthetic-smtp-secret')->assertSee('smtp.example.com');
    }
    public function test_revoke_and_stale_revision_reject_writes(): void
    {
        $service=app(PlatformTenantSmtp::class);
        $service->save($this->actor,10,$this->input(),'Synthetic-smtp-secret');
        try { $service->save($this->actor,10,$this->input(),'Synthetic-other-secret'); $this->fail('Stale revision accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]);
        $this->actingAs($this->actor,'clubunio')->get('/platform/tenants/10/smtp')->assertForbidden();
        try { $service->save($this->actor,10,$this->input(['revision'=>1]),'Synthetic-other-secret'); $this->fail('Revoked actor accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
    }

    public function test_mail_fake_prevents_dynamic_transport_or_dns_access(): void
    {
        app(PlatformTenantSmtp::class)->save($this->actor,10,$this->input(),'Synthetic-smtp-secret');
        $this->instance(PlatformSmtpDns::class,new class extends PlatformSmtpDns { public function addresses(string $host): array { throw new \LogicException('DNS must not run under mail fake'); } });
        \Illuminate\Support\Facades\Mail::fake();
        $this->assertInstanceOf(\Illuminate\Support\Testing\Fakes\MailFake::class,app(TenantMailSettings::class)->mailer(10));
        \Illuminate\Support\Facades\Mail::assertNothingSent();
    }

    public function test_existing_smtp_configuration_is_reviewable_and_edit_reopens_after_error(): void
    {
        app(PlatformTenantSmtp::class)->save($this->actor,10,$this->input(),'Synthetic-smtp-secret');
        $url='/platform/tenants/10/smtp';
        $this->actingAs($this->actor,'clubunio');
        $html=$this->get($url)->assertOk()->getContent();
        $document=new \DOMDocument;
        @$document->loadHTML($html);
        $xpath=new \DOMXPath($document);
        $this->assertSame(0,$xpath->query('//details[@id="smtp-edit"][@open]')->length);
        $this->assertSame(1,$xpath->query('//details[@id="smtp-edit"]//input[@name="revision"][@value="1"]')->length);
        $this->from($url)->post($url,$this->input(['revision'=>1,'port'=>25])+['password'=>'Synthetic-smtp-secret'])->assertSessionHasErrors('port');
        $invalid=$this->get($url)->assertOk()->assertDontSee('Synthetic-smtp-secret')->getContent();
        @$document->loadHTML($invalid);
        $this->assertSame(1,(new \DOMXPath($document))->query('//details[@id="smtp-edit"][@open]')->length);
    }
}
