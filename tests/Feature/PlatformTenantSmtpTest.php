<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{BackofficeReadContext,PlatformSmtpDns,PlatformTenantSmtp,TenantMailSettings};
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
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,slug text);
CREATE TABLE clubora.tenant_settings(tenant_id integer,area text,key text,is_secret boolean,encrypted_value text);
CREATE TABLE clubora.notifications(tenant_id integer,account_id integer,object_type text,object_id integer,read_at text);
CREATE TABLE clubora.workspace_tasks(id integer PRIMARY KEY,tenant_id integer);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.platform_tenant_smtp(tenant_id integer PRIMARY KEY,revision integer,enabled boolean,encrypted_config text,actor_id integer,updated_at text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club admin');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One','one'),(20,'Two','two');
INSERT INTO clubora.tenant_accounts VALUES(10,2,'admin'),(20,2,'trainer');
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

    public function test_club_admin_can_configure_graph_with_private_credentials_and_cannot_manage_another_club(): void
    {
        $admin = Account::findOrFail(2);
        $club = \App\ClubUnio\Models\Tenant::findOrFail(10);
        $other = \App\ClubUnio\Models\Tenant::findOrFail(20);
        $service = app(PlatformTenantSmtp::class);
        $directory = '11223344-5566-4789-9012-abcdef123456';
        $client = 'fedcba98-7654-4321-aaaa-bbbbccccdddd';
        $input = $this->input(['provider' => 'microsoft365', 'directory_id' => $directory, 'client_id' => $client]);

        $this->assertTrue($service->canManageClub($admin, $club));
        $this->assertFalse($service->canManageClub($admin, $other));
        $service->saveForClub($admin, $club, $input, 'synthetic-graph-secret');
        $this->assertArrayNotHasKey('password', $service->metadata($club->id));
        $this->assertSame('microsoft365', $service->metadata($club->id)['provider']);
        $this->assertStringNotContainsString('synthetic-graph-secret', DB::connection('clubunio')->table('clubora.platform_changes')->value('details'));
        $this->assertFalse($service->configured($other->id));

        $tokenUrl = "https://login.microsoftonline.com/$directory/oauth2/v2.0/token";
        $sendUrl = 'https://graph.microsoft.com/v1.0/users/club%40example.com/sendMail';
        Http::fake([$tokenUrl => Http::response(['access_token' => 'synthetic-token', 'expires_in' => 3600]),
            $sendUrl => Http::response(null, 202)]);
        config(['mail.mailers.clubunio_test.transport' => 'array', 'clubunio-message-delivery.enabled' => false,
            'clubunio-integrations.test_mail_enabled' => true]);
        $service->mailer($club->id)->raw('Synthetic message', fn ($mail) => $mail
            ->from('club@example.com')->to('member@example.com')->subject('Club message'));
        Http::assertNothingSent();

        $mail = (new \Symfony\Component\Mime\Email())->from('club@example.com')->to('member@example.com')
            ->bcc('private@example.com')->subject('Club message')->text('Synthetic message');
        $service->mailer($club->id)->getSymfonyTransport()->send($mail);
        Http::assertSent(fn ($request) => $request->url() === $tokenUrl
            && $request['scope'] === 'https://graph.microsoft.com/.default'
            && $request['client_id'] === $client && $request['client_secret'] === 'synthetic-graph-secret');
        Http::assertSent(fn ($request) => $request->url() === $sendUrl
            && $request->hasHeader('Authorization', 'Bearer synthetic-token')
            && str_contains(base64_decode($request->body()), 'Bcc: private@example.com')
            && str_contains(base64_decode($request->body()), 'To: member@example.com'));
        Http::assertSentCount(2);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->saveForClub($admin, $other, $input, 'synthetic-graph-secret');
    }

    public function test_club_settings_use_the_current_workspace_and_require_club_admin_role(): void
    {
        \Filament\Facades\Filament::getPanel('clubunio')->navigation(false);
        // The SQLite fixture cannot select schema-qualified wildcards in the read snapshot.
        $reads = \Mockery::mock(new BackofficeReadContext);
        $reads->shouldReceive('during')->andReturnUsing(fn ($request, $next) => $next($request));
        $this->app->instance(BackofficeReadContext::class, $reads);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id', 20)->update(['role' => 'office']);
        $context = ['tenant' => 10, 'revision' => 'smtp-workspace-test'];
        $this->actingAs(Account::findOrFail(2), 'clubunio')
            ->withSession(['clubunio_context.2' => $context])
            ->get('/mail-transport?provider=microsoft365')
            ->assertOk()->assertSee(trans('platform_smtp.client_secret'))->assertSee('name="_workspace"', false);

        $this->post('/mail-transport', $this->input() + [
            'tenant_id' => 20, '_workspace' => Crypt::encryptString(json_encode($context)),
            'password' => 'Synthetic-club-smtp-secret',
        ])->assertRedirect(route('clubunio.smtp.show'));

        $service = app(PlatformTenantSmtp::class);
        $this->assertTrue($service->configured(10));
        $this->assertFalse($service->configured(20));
        $this->withSession(['clubunio_context.2' => ['tenant' => 20, 'revision' => 'other-club']])
            ->get('/mail-transport')->assertForbidden();
    }

    public function test_guided_graph_handoff_binds_club_mailbox_and_profile_revision(): void
    {
        config(['app.url' => 'https://app.example.invalid']);
        $context = ['tenant' => 10, 'revision' => 'graph-setup-workspace'];
        $this->actingAs(Account::findOrFail(2), 'clubunio')->withSession(['clubunio_context.2' => $context]);
        $download = $this->post('/mail-transport/microsoft-365/download', [
            '_workspace' => Crypt::encryptString(json_encode($context)), 'sender' => 'club@example.com', 'secret_months' => 24,
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, preg_match("/FromBase64String\('([^']+)'\)/", $download->getContent(), $matches));
        $configuration = json_decode(base64_decode($matches[1]), true);
        $callback = '/mail-transport/microsoft-365/handoff';
        $this->assertSame('https://app.example.invalid'.$callback, $configuration['callback']);
        $directory = '11223344-5566-4789-9012-abcdef123456';
        $payload = [
            'directory_id' => $directory, 'client_id' => 'fedcba98-7654-4321-aaaa-bbbbccccdddd',
            'password' => 'synthetic-guided-secret', 'expires_at' => now()->addMonths(24)->format(DATE_ATOM),
            'sender' => 'falsified@example.com', 'tenant_id' => 20,
        ];
        Http::fake(["https://login.microsoftonline.com/$directory/oauth2/v2.0/token" =>
            Http::response(['access_token' => 'synthetic-token', 'expires_in' => 3600])]);
        $this->postJson($callback, $payload)->assertForbidden();
        $this->withToken($configuration['token'])->postJson($callback, $payload)->assertOk()->assertJson(['saved' => true]);
        $this->postJson($callback, $payload)->assertConflict();
        Http::assertSentCount(1);

        $smtp = app(PlatformTenantSmtp::class);
        $profile = $smtp->metadata(10);
        $this->assertSame('club@example.com', $profile['from_address']);
        $this->assertSame($payload['expires_at'], $profile['expires_at']);
        $this->assertFalse($profile['enabled']);
        $this->assertSame(0, $smtp->metadata(20)['revision']);

        $smtp->saveForClub(Account::findOrFail(2), \App\ClubUnio\Models\Tenant::findOrFail(10), [
            'revision' => 1, 'enabled' => true, 'provider' => 'microsoft365',
            'directory_id' => $payload['directory_id'], 'client_id' => $payload['client_id'],
            'from_address' => 'club@example.com', 'reason' => 'Enable verified profile',
        ], null);
        $rotation = $this->post('/mail-transport/microsoft-365/download', [
            '_workspace' => Crypt::encryptString(json_encode($context)), 'sender' => 'club@example.com', 'secret_months' => 12,
        ])->assertOk();
        $this->assertSame(1, preg_match("/FromBase64String\('([^']+)'\)/", $rotation->getContent(), $matches));
        $rotationSetup = json_decode(base64_decode($matches[1]), true);
        $this->assertTrue($rotationSetup['rotate']);
        $this->withToken($rotationSetup['token'])->postJson($callback, [
            'client_id' => 'fb6f7065-501a-42d2-b230-717577db468e',
        ] + $payload)->assertConflict();
        $this->postJson($callback, ['password' => 'synthetic-rotation-secret'] + $payload)->assertOk();
        Http::assertSentCount(2);
        $this->assertTrue($smtp->configured(10));
        $this->assertSame(3, $smtp->metadata(10)['revision']);
    }

    public function test_office365_password_cannot_be_used_or_carried_into_another_connection(): void
    {
        $service = app(PlatformTenantSmtp::class);
        try {
            $service->save($this->actor, 10, $this->input(['host' => 'SMTP.Office365.COM']), 'synthetic-password');
            $this->fail('Exchange Online password transport accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('host', $e->errors());
        }
        $service->save($this->actor, 10, $this->input(['host' => 'smtp.office365.com', 'enabled' => false]), 'synthetic-password');
        $this->assertTrue($service->metadata(10)['legacy_microsoft']);
        DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->update(['enabled' => true]);
        try {
            $service->mailer(10);
            $this->fail('Active old Exchange Online password configuration was used');
        } catch (\RuntimeException $e) {
            $this->assertSame('SMTP_MICROSOFT365_REQUIRES_GRAPH', $e->getMessage());
        }
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->save($this->actor, 10, $this->input(['revision' => 1, 'host' => 'smtp.another.example.com']), null);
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
