<?php
namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxProviderTransport;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxTransportException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SandboxProviderTransportTest extends TestCase
{
    private const ID = '12345678-1234-1234-1234-123456789abc';
    protected function setUp(): void { parent::setUp(); config(['app.key'=>'base64:'.base64_encode(str_repeat('k',32))]); Http::preventStrayRequests(); }
    private function connection(string $provider): IntegrationConnection {
        $credentials = match($provider) {
            'stripe'=>['api_key'=>'sk_test_fixture123456','account_id'=>'acct_fixture123'],
            'sumup'=>['api_key'=>'sup_sk_fixture123456','merchant_code'=>'MABC123'],
            default=>['customer_id'=>'123456','terminal_id'=>'12345678','authorization'=>'Basic '.base64_encode('API_123456_123:fixture-password')],
        };
        return (new IntegrationConnection)->forceFill(['provider'=>$provider,'mode'=>'sandbox','status'=>'ready','credentials'=>$credentials]);
    }
    private function attempt(array $extra=[]): array { return array_replace(['reference'=>'cu-fixture123','amount_minor'=>1250,'currency'=>'CHF','return_url'=>'https://dev.clubunio.ch/payment/return','notify_url'=>'https://dev.clubunio.ch/payment/notify','idempotency_key'=>'fixture-idempotency','request_id'=>'fixture-request','external_checkout_id'=>null,'external_payment_id'=>null],$extra); }
    private function stripe(array $extra=[]): array { return array_replace(['id'=>'cs_test_fixture123','object'=>'checkout.session','livemode'=>false,'client_reference_id'=>'cu-fixture123','amount_total'=>1250,'currency'=>'chf','payment_status'=>'unpaid','status'=>'open','payment_intent'=>null,'url'=>'https://checkout.stripe.com/c/pay/cs_test_fixture123'],$extra); }
    private function sumup(array $extra=[]): array { return array_replace(['id'=>self::ID,'checkout_reference'=>'cu-fixture123','merchant_code'=>'MABC123','amount'=>12.50,'currency'=>'CHF','status'=>'PENDING','hosted_checkout_url'=>'https://checkout.sumup.com/pay/'.self::ID],$extra); }
    private function fakeStripe(callable $checkout): void { Http::fake(fn($r)=>match(parse_url($r->url(),PHP_URL_PATH)) {'/v1/account'=>Http::response(['id'=>'acct_fixture123']),'/v1/balance'=>Http::response(['livemode'=>false]),default=>$checkout($r)}); }
    public function test_stripe_create_pins_version_idempotency_and_current_parameter(): void {
        $this->fakeStripe(function($r){$this->assertSame(['2026-11-18.endive'],$r->header('Stripe-Version')); $this->assertSame(['fixture-idempotency'],$r->header('Idempotency-Key')); $this->assertSame(['card'],$r['allowed_payment_method_types']); $this->assertArrayNotHasKey('payment_method_types',$r->data()); return Http::response($this->stripe());});
        $created=(new SandboxProviderTransport)->create($this->connection('stripe'),$this->attempt()); $this->assertSame('cs_test_fixture123',$created['external_checkout_id']); $this->assertSame('pending',$created['status']);
    }
    public function test_stripe_paid_requires_matching_expanded_intent(): void {
        $this->fakeStripe(fn()=>Http::response($this->stripe(['status'=>'complete','payment_status'=>'paid','payment_intent'=>['id'=>'pi_fixture','livemode'=>false,'status'=>'succeeded','amount'=>1250,'amount_received'=>1250,'currency'=>'chf','metadata'=>['reference'=>'cu-fixture123']]])));
        $s=(new SandboxProviderTransport)->read($this->connection('stripe'),$this->attempt(['external_checkout_id'=>'cs_test_fixture123'])); $this->assertSame('paid',$s['status']); $this->assertSame('pi_fixture',$s['external_payment_id']);
    }
    public function test_stripe_decline_keeps_reusable_checkout_pending(): void {
        $this->fakeStripe(fn()=>Http::response($this->stripe(['payment_intent'=>['id'=>'pi_fixture','status'=>'requires_payment_method','last_payment_error'=>['code'=>'card_declined']]])));
        $this->assertSame('pending',(new SandboxProviderTransport)->read($this->connection('stripe'),$this->attempt(['external_checkout_id'=>'cs_test_fixture123']))['status']);
    }
    public function test_stripe_account_mismatch_is_rejected(): void {
        Http::fake(['*/account'=>Http::response(['id'=>'acct_other']),'*/balance'=>Http::response(['livemode'=>false])]); $this->expectExceptionMessage('sandbox_account_mismatch'); (new SandboxProviderTransport)->verify($this->connection('stripe'));
    }
    public function test_write_timeout_is_uncertain_and_does_not_retry(): void {
        $calls=0; $this->fakeStripe(function()use(&$calls){$calls++;throw new ConnectionException('private-provider-details');}); try {(new SandboxProviderTransport)->create($this->connection('stripe'),$this->attempt()); $this->fail();} catch(SandboxTransportException $e) {$this->assertTrue($e->uncertain());$this->assertTrue($e->retryable());$this->assertSame('provider_transport_failed',$e->getMessage());} $this->assertSame(1,$calls); Http::assertSentCount(2);
    }
    public function test_sumup_create_uses_distinct_notification_and_navigation_urls(): void {
        Http::fake(function($r){if(str_contains($r->url(),'/v1/merchants/'))return Http::response(['merchant_code'=>'MABC123','sandbox'=>true,'default_currency'=>'CHF']);$this->assertSame(12.5,$r['amount']);$this->assertSame('https://dev.clubunio.ch/payment/notify',$r['return_url']);$this->assertSame('https://dev.clubunio.ch/payment/return',$r['redirect_url']);return Http::response($this->sumup());});
        $this->assertSame(self::ID,(new SandboxProviderTransport)->create($this->connection('sumup'),$this->attempt())['external_checkout_id']);
    }
    public function test_sumup_recovers_by_reference_without_post(): void {
        Http::fake(fn($r)=>str_contains($r->url(),'/v1/merchants/')?Http::response(['merchant_code'=>'MABC123','sandbox'=>true,'default_currency'=>'CHF']):Http::response([$this->sumup()]));
        $this->assertSame(self::ID,(new SandboxProviderTransport)->recoverCreate($this->connection('sumup'),$this->attempt())['external_checkout_id']); Http::assertNotSent(fn($r)=>$r->method()==='POST');
    }
    public function test_sumup_refuses_live_merchant_despite_key_prefix(): void {
        Http::fake(['*'=>Http::response(['merchant_code'=>'MABC123','sandbox'=>false,'default_currency'=>'CHF'])]); $this->expectExceptionMessage('sandbox_account_mismatch');(new SandboxProviderTransport)->verify($this->connection('sumup'));
    }
    private function fakeSaferpay(callable $payment): void {
        Http::fake(function($r)use($payment){if($r->method()==='GET'){$this->assertSame(['1.55'],$r->header('Saferpay-ApiVersion'));$this->assertSame(['application/json'],$r->header('Content-Type')); return Http::response(['TerminalId'=>'12345678','Type'=>'ECOM','PaymentMethods'=>[['Currencies'=>['CHF']]]]);}return $payment($r);});
    }
    private function transaction(string $status): array {return ['Transaction'=>['Id'=>'transaction-fixture','Type'=>'PAYMENT','Status'=>$status,'OrderId'=>'cu-fixture123','Amount'=>['Value'=>'1250','CurrencyCode'=>'CHF']]];}
    private function saferpayResponse($r,array $data){return Http::response(['ResponseHeader'=>['SpecVersion'=>'1.55','RequestId'=>$r['RequestHeader']['RequestId']]]+$data);}
    public function test_saferpay_initialization_binds_terminal_and_callbacks(): void {
        $this->fakeSaferpay(function($r){$this->assertSame('fixture-request',$r['RequestHeader']['RequestId']);$this->assertSame('ClubUnio cu-fixture123',$r['Payment']['Description']);$this->assertSame(['Value'=>'1250','CurrencyCode'=>'CHF'],$r['Payment']['Amount']);$this->assertSame('cu-fixture123',$r['Payment']['OrderId']);$this->assertSame(['Url'=>'https://dev.clubunio.ch/payment/return'],$r['ReturnUrl']);return $this->saferpayResponse($r,['Token'=>'token-fixture','RedirectUrl'=>'https://test.saferpay.com/vt2/api/PaymentPage/123456/12345678/token-fixture']);});
        $this->assertSame('token-fixture',(new SandboxProviderTransport)->create($this->connection('saferpay'),$this->attempt())['external_checkout_id']);
    }
    public function test_saferpay_authorized_requires_capture_and_is_not_paid(): void {
        $this->fakeSaferpay(fn($r)=>$this->saferpayResponse($r,$this->transaction('AUTHORIZED')));$s=(new SandboxProviderTransport)->read($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture','signal'=>'notification']));$this->assertSame('pending',$s['status']);$this->assertTrue($s['requires_capture']);
    }
    public function test_saferpay_decline_is_normalized_without_sensitive_error_body(): void {
        $this->fakeSaferpay(fn()=>Http::response(['ErrorName'=>'TRANSACTION_DECLINED','Behavior'=>'DO_NOT_RETRY','ErrorMessage'=>'private'],402));$s=(new SandboxProviderTransport)->read($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture','signal'=>'browser_return']));$this->assertSame('failed',$s['status']);$this->assertArrayNotHasKey('ErrorMessage',$s);
    }
    public function test_saferpay_capture_uses_persisted_identity_and_verifies_inquire(): void {
        $count=0;$this->fakeSaferpay(function($r)use(&$count){if(str_ends_with($r->url(),'/Capture')){$this->assertSame('capture-durable',$r['RequestHeader']['RequestId']);$this->assertSame(1,$r['RequestHeader']['RetryIndicator']);return $this->saferpayResponse($r,['Status'=>'CAPTURED','CaptureId'=>'capture-fixture']);}return $this->saferpayResponse($r,$this->transaction(++$count===1?'AUTHORIZED':'CAPTURED'));});
        $s=(new SandboxProviderTransport)->capture($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture','external_payment_id'=>'transaction-fixture','capture_request_id'=>'capture-durable','capture_retry_indicator'=>1]));$this->assertSame('paid',$s['status']);$this->assertSame(2,$count);
    }
    public function test_saferpay_never_asserts_without_signal(): void {
        $this->fakeSaferpay(fn()=>throw new \LogicException('Assert must not run'));$this->expectExceptionMessage('saferpay_signal_required');(new SandboxProviderTransport)->read($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture']));
    }
    public function test_credentials_and_callback_userinfo_rejected_before_http(): void {
        Http::fake();$this->expectExceptionMessage('invalid_callback_url');(new SandboxProviderTransport)->create($this->connection('stripe'),$this->attempt(['return_url'=>'https://attacker@dev.clubunio.ch/return']));
    }
    public function test_sumup_paid_requires_authoritative_merchant_transaction(): void {
        $transaction='87654321-1234-1234-1234-123456789abc';
        Http::fake(function($r)use($transaction){
            if(str_contains($r->url(),'/v1/merchants/'))return Http::response(['merchant_code'=>'MABC123','sandbox'=>true,'default_currency'=>'CHF']);
            if(str_contains($r->url(),'/v2.1/'))return Http::response(['id'=>$transaction,'status'=>'SUCCESSFUL','merchant_code'=>'MABC123','amount'=>12.5,'currency'=>'CHF']);
            return Http::response($this->sumup(['status'=>'PAID','transactions'=>[['id'=>$transaction,'status'=>'SUCCESSFUL']]]));
        });
        $s=(new SandboxProviderTransport)->read($this->connection('sumup'),$this->attempt(['external_checkout_id'=>self::ID]));
        $this->assertSame('paid',$s['status']);$this->assertSame($transaction,$s['external_payment_id']);
    }
    public function test_stripe_amount_mismatch_cannot_mark_paid(): void {
        $this->fakeStripe(fn()=>Http::response($this->stripe(['amount_total'=>1251])));
        $this->expectExceptionMessage('provider_state_mismatch');
        (new SandboxProviderTransport)->read($this->connection('stripe'),$this->attempt(['external_checkout_id'=>'cs_test_fixture123']));
    }
    public function test_sumup_ambiguous_reference_does_not_retry_create(): void {
        Http::fake(fn($r)=>str_contains($r->url(),'/v1/merchants/')?Http::response(['merchant_code'=>'MABC123','sandbox'=>true,'default_currency'=>'CHF']):Http::response([$this->sumup(),$this->sumup()]));
        $this->expectExceptionMessage('ambiguous_provider_reference');
        (new SandboxProviderTransport)->recoverCreate($this->connection('sumup'),$this->attempt());
    }
    public function test_saferpay_already_captured_never_captures_twice(): void {
        $this->fakeSaferpay(function($r){$this->assertStringEndsWith('/Inquire',$r->url());return $this->saferpayResponse($r,$this->transaction('CAPTURED'));});
        $s=(new SandboxProviderTransport)->capture($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture','external_payment_id'=>'transaction-fixture','capture_request_id'=>'capture-durable']));
        $this->assertSame('paid',$s['status']);Http::assertSentCount(2);
    }
    public function test_post_capture_timeout_remains_uncertain(): void {
        $inquiries=0;$this->fakeSaferpay(function($r)use(&$inquiries){
            if(str_ends_with($r->url(),'/Capture'))return $this->saferpayResponse($r,['Status'=>'CAPTURED','CaptureId'=>'capture-fixture']);
            if(++$inquiries===2)throw new ConnectionException('private timeout');
            return $this->saferpayResponse($r,$this->transaction('AUTHORIZED'));
        });
        try {(new SandboxProviderTransport)->capture($this->connection('saferpay'),$this->attempt(['external_checkout_id'=>'token-fixture','external_payment_id'=>'transaction-fixture','capture_request_id'=>'capture-durable']));$this->fail();}
        catch(SandboxTransportException $e){$this->assertTrue($e->uncertain());$this->assertSame('provider_transport_failed',$e->errorCode());}
    }
    public function test_redirect_is_rejected_and_never_followed(): void {
        Http::fake(['*'=>Http::response('',302,['Location'=>'https://attacker.example/'])]);
        $this->expectExceptionMessage('provider_http_302');(new SandboxProviderTransport)->verify($this->connection('stripe'));
    }

}
