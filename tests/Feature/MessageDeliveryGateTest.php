<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MobilePushEnvelope, MobilePushFcm, MobilePushOutbox, MobilePushReady};
use App\ClubUnio\Services\{CampaignMailQueue, KeycloakMigrationGateway, MessageDeliveryGate, TestOutboxDispatcher};
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Email;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MessageDeliveryGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-message-delivery.enabled'=>false,'clubunio-message-delivery.not_before'=>'2026-12-10T00:00:00+01:00']);
        Http::preventStrayRequests();Http::fake();
    }

    protected function tearDown(): void { Carbon::setTestNow();parent::tearDown(); }

    public function test_configuration_defaults_closed(): void
    {
        $config=require base_path('config/clubunio-message-delivery.php');
        $this->assertFalse($config['enabled']);
        $this->assertFalse(app(MessageDeliveryGate::class)->allowed());
    }

    public function test_exact_swiss_cutover_and_manual_release_are_both_required(): void
    {
        $gate=app(MessageDeliveryGate::class);config(['clubunio-message-delivery.enabled'=>true]);
        Carbon::setTestNow('2026-12-09T22:59:59Z');$this->assertFalse($gate->allowed());
        Carbon::setTestNow('2026-12-09T23:00:00Z');$this->assertTrue($gate->allowed());
        config(['clubunio-message-delivery.enabled'=>false]);Carbon::setTestNow('2026-12-11T12:00:00Z');$this->assertFalse($gate->allowed());
        foreach(['invalid','',null] as $value){config(['clubunio-message-delivery.enabled'=>true,'clubunio-message-delivery.not_before'=>$value]);$this->assertFalse($gate->allowed());}
    }

    public function test_smtp_marketing_identity_and_unknown_mailers_cannot_escape(): void
    {
        foreach(['smtp','clubunio_marketing','clubunio_identity','ondemand']as$name){
            config(['mail.mailers.'.$name.'.transport'=>'smtp','clubunio-integrations.test_mail_enabled'=>true,'clubunio-marketing.mail_enabled'=>true]);
            $event=new MessageSending((new Email)->from('sender@example.invalid')->to('recipient@example.invalid')->subject('Synthetic'),['mailer'=>$name]);
            $this->assertFalse(app(MessageDeliveryGate::class)->handle($event));
        }
        Http::assertNothingSent();
    }

    public function test_non_network_array_rendering_retains_existing_mail_policy(): void
    {
        config(['mail.mailers.array.transport'=>'array','clubunio-integrations.test_mail_enabled'=>true]);
        $event=new MessageSending((new Email)->from('sender@example.invalid')->to('recipient@example.invalid')->subject('Synthetic'),['mailer'=>'array']);
        $this->assertNull(app(MessageDeliveryGate::class)->handle($event));
        $this->assertStringStartsWith('[ClubUnio TEST]',$event->message->getSubject());
        Http::assertNothingSent();
    }

    public function test_workers_do_not_claim_rows_or_read_push_credentials_when_locked(): void
    {
        $this->assertSame(['accepted'=>0,'failed'=>0],app(TestOutboxDispatcher::class)->dispatch('registration_events'));
        $this->assertFalse(app(CampaignMailQueue::class)->enabled());
        $this->assertFalse(app(MobilePushReady::class)->available());
        $this->assertFalse(app(MobilePushOutbox::class)->deliverOne());
        $this->assertSame(['state'=>'attention','code'=>'prelaunch_held'],app(MobilePushFcm::class)->send([], 'invalid',new MobilePushEnvelope(1,1,'planning',1,'00000000-0000-4000-8000-000000000001')));
        Http::assertNothingSent();
    }

    public function test_both_keycloak_mail_paths_stop_before_identity_lookup(): void
    {
        $gateway=app(KeycloakMigrationGateway::class);
        foreach(['invite','inviteApplicant']as$method){
            try {
                if($method==='invite')$gateway->invite('synthetic','recipient@example.invalid');
                else $gateway->inviteApplicant('synthetic','recipient@example.invalid','de');
                $this->fail('Expected prelaunch block');
            }catch(HttpException $e){$this->assertSame(423,$e->getStatusCode());}
        }
        Http::assertNothingSent();
    }

    public function test_wallet_worker_does_not_touch_credentials_passes_or_retry_state_when_held(): void
    {
        $wallet = $this->getMockBuilder(\App\ClubUnio\Wallet\MemberWalletService::class)
            ->onlyMethods(['available', 'passes', 'registrations'])->getMock();
        foreach (['available', 'passes', 'registrations'] as $method) $wallet->expects($this->never())->method($method);
        $this->assertSame(['refreshed'=>0,'sent'=>0,'failed'=>0,'configured'=>false,'held'=>true], $wallet->refreshAndNotify());
        try {
            app(\App\ClubUnio\Wallet\AppleWalletPush::class)->send('invalid', 'invalid');
            $this->fail('Expected direct APNs block before credential/curl access');
        } catch (HttpException $e) { $this->assertSame(423, $e->getStatusCode()); }
        Http::assertNothingSent();
    }

    public function test_meta_publish_and_direct_transport_are_held_before_database_or_http(): void
    {
        $publisher = app(\App\ClubUnio\Services\SocialMetaTestPublisher::class);
        config(['clubunio-social.test_enabled'=>true,'clubunio-social.dev_origin'=>'https://dev.clubunio.ch',
            'app.url'=>'https://dev.clubunio.ch','clubunio-social.tenant_id'=>1,
            'clubunio-social.facebook'=>['id'=>'123456789','token'=>'synthetic']]);
        $this->assertNull($publisher->target(1,'facebook','https://dev.clubunio.ch'));
        foreach (['publish','deliver'] as $method) {
            try {
                if ($method === 'publish') $publisher->publish(new \App\ClubUnio\Models\Tenant, new \App\ClubUnio\Models\Account, 'synthetic', 1, 'facebook');
                else $publisher->deliver(1, (object) ['caption'=>'Synthetic'], 'facebook', ['id'=>'123456789','token'=>'synthetic']);
                $this->fail('Expected prelaunch Meta block');
            } catch (HttpException $e) { $this->assertSame(423, $e->getStatusCode()); }
        }
        Http::assertNothingSent();
    }

    public function test_external_notification_channels_are_held_but_internal_database_events_remain(): void
    {
        $gate=app(MessageDeliveryGate::class);$notification=new Notification;
        $this->assertNull($gate->handleNotification(new NotificationSending(new \stdClass,$notification,'database')));
        foreach(['mail','broadcast','sms','fcm']as$channel)$this->assertFalse($gate->handleNotification(new NotificationSending(new \stdClass,$notification,$channel)));
    }
}
