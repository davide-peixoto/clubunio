<?php
namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\{RaiseNowOfflineClient,RaiseNowFixtureTransport};
use Illuminate\Cache\{ArrayStore,Repository};
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class RaiseNowOfflineClientTest extends TestCase
{
    private Repository $cache;
    private function context(array $extra=[]): array { return $extra+['mode'=>'simulation','tenant_id'=>10,'connection_id'=>2,'credential_version'=>1]; }
    private function credentials(): array { return ['client_id'=>'fixture-client-one','client_secret'=>'fixture-secret-one']; }
    private function token(string $token='fixture-token-one',int $expires=3600): array { return ['status'=>200,'json'=>['token_type'=>'Bearer','access_token'=>$token,'expires_in'=>$expires]]; }
    private function response(int $status=200): array { return ['status'=>$status,'json'=>['last_status'=>'pending']]; }
    private function request(): array { return ['method'=>'GET','path'=>'/payments/12345678-1234-4234-8234-123456789abc']; }
    protected function setUp(): void
    {
        parent::setUp();$this->cache=new Repository(new ArrayStore);
        config(['app.key'=>'base64:'.base64_encode(str_repeat('a',32))]);Http::preventStrayRequests();
    }
    public function test_token_reuse_gzip_fixed_origin_and_encrypted_storage(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token(),$this->response(),$this->response()]);
        $client=new RaiseNowOfflineClient($transport,$this->cache);
        $one=$client->request($this->context(),$this->credentials(),$this->request());
        $client->request($this->context(),$this->credentials(),$this->request());
        $requests=$transport->requests();$this->assertCount(3,$requests);
        $this->assertSame('/oauth2/token',$requests[0]['path']);$this->assertFalse($requests[0]['bearer']);
        $this->assertTrue($requests[1]['gzip']);$this->assertSame($requests[1]['authorization_hash'],$requests[2]['authorization_hash']);
        $storage=serialize($this->cache->getStore());
        foreach (['fixture-token-one','fixture-secret-one','fixture-client-one'] as $secret) {
            $this->assertStringNotContainsString($secret,$storage);
            $this->assertStringNotContainsString($secret,json_encode($one));
            $this->assertStringNotContainsString($secret,print_r($client,true));
        }
        $this->assertSame('{}',json_encode($client));Http::assertNothingSent();
    }
    public function test_cache_is_scoped_by_tenant_connection_and_credential_version(): void
    {
        $fixtures=[];foreach(range(1,4)as$i){$fixtures[]=$this->token('fixture-token-'.$i);$fixtures[]=$this->response();}
        $transport=new RaiseNowFixtureTransport($fixtures);$client=new RaiseNowOfflineClient($transport,$this->cache);
        foreach ([[],['tenant_id'=>20],['connection_id'=>3],['credential_version'=>2]] as $extra)$client->request($this->context($extra),$this->credentials(),$this->request());
        $this->assertCount(8,$transport->requests());
        $hashes=array_column(array_filter($transport->requests(),fn($r)=>$r['bearer']),'authorization_hash');$this->assertCount(4,array_unique($hashes));
    }
    public function test_expiry_is_refreshed_early(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token('fixture-token-old',100),$this->response(),$this->token('fixture-token-new'),$this->response()]);$client=new RaiseNowOfflineClient($transport,$this->cache);
        $client->request($this->context(),$this->credentials(),$this->request());$this->travel(91)->seconds();
        $client->request($this->context(),$this->credentials(),$this->request());
        $this->assertCount(4,$transport->requests());$this->travelBack();
    }
    public function test_get_401_refreshes_once_and_stops_after_second_401(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token(),$this->response(401),$this->token('fixture-token-new'),$this->response(401)]);
        $result=(new RaiseNowOfflineClient($transport,$this->cache))->request($this->context(),$this->credentials(),$this->request());
        $this->assertSame(401,$result['status_code']);$this->assertCount(4,$transport->requests());
    }
    public function test_payment_post_is_never_retried_even_after_401(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token(),$this->response(401),$this->token('fixture-token-must-not-use')]);
        $result=(new RaiseNowOfflineClient($transport,$this->cache))->request($this->context(),$this->credentials(),['method'=>'POST','path'=>'/payments','body'=>['test_mode'=>true]]);
        $this->assertSame(401,$result['status_code']);$this->assertCount(2,$transport->requests());
    }
    public function test_redirects_and_server_failures_are_not_followed_or_retried(): void
    {
        foreach ([302,429,500,503] as $status) {
            $transport=new RaiseNowFixtureTransport([$this->token(),$this->response($status)]);
            $result=(new RaiseNowOfflineClient($transport,new Repository(new ArrayStore)))->request($this->context(),$this->credentials(),$this->request());
            $this->assertSame($status,$result['status_code']);$this->assertCount(2,$transport->requests());
        }
    }
    public function test_foreign_hosts_invalid_paths_live_mode_and_real_credentials_are_rejected_before_transport(): void
    {
        $transport=new RaiseNowFixtureTransport([]);$client=new RaiseNowOfflineClient($transport,$this->cache);
        foreach ([[$this->context(['mode'=>'live']),$this->credentials(),$this->request()],
            [$this->context(),['client_id'=>'real','client_secret'=>'secret'],$this->request()],
            [$this->context(),$this->credentials(),['method'=>'GET','path'=>'https://evil.invalid/payments']],
            [$this->context(),$this->credentials(),['method'=>'GET','path'=>'//evil.invalid']],
            [$this->context(),$this->credentials(),['method'=>'GET','path'=>'/payments/../oauth2/token']],
            [$this->context(),$this->credentials(),$this->request()+['headers'=>['Authorization'=>'evil']]]] as [$ctx,$credentials,$request]) {
            try{$client->request($ctx,$credentials,$request);$this->fail('Unsafe request accepted');}catch(\LogicException){$this->assertTrue(true);}
        }
        $this->assertCount(0,$transport->requests());Http::assertNothingSent();
    }
    public function test_malformed_token_and_transport_failures_are_sanitized(): void
    {
        foreach ([['status'=>401,'json'=>['error_description'=>'fixture-secret-one']],['status'=>200,'json'=>['token_type'=>'Bearer','access_token'=>'fixture-token-one','expires_in'=>0]]] as $token) {
            $transport=new RaiseNowFixtureTransport([$token]);
            try{(new RaiseNowOfflineClient($transport,new Repository(new ArrayStore)))->request($this->context(),$this->credentials(),$this->request());$this->fail('Invalid token accepted');}
            catch(\RuntimeException $e){$this->assertSame('invalid_offline_token_response',$e->getMessage());$this->assertNull($e->getPrevious());}
        }
        $transport=new RaiseNowFixtureTransport([$this->token()]);
        try{(new RaiseNowOfflineClient($transport,$this->cache))->request($this->context(),$this->credentials(),$this->request());$this->fail('Missing fixture accepted');}
        catch(\RuntimeException $e){$this->assertSame('offline_payment_transport_failed',$e->getMessage());}
    }
    public function test_public_response_redacts_token_fields_and_routed_fixtures_work_with_cached_token(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token()+['request_method'=>'POST','request_path'=>'/oauth2/token'],$this->response()+['request_method'=>'GET','request_path'=>$this->request()['path']]]);
        (new RaiseNowOfflineClient($transport,$this->cache))->request($this->context(),$this->credentials(),$this->request());
        $transport=new RaiseNowFixtureTransport([$this->token()+['request_path'=>'/oauth2/token'],['status'=>200,'json'=>['access_token'=>'hidden','nested'=>['client_secret'=>'hidden','safe'=>true]],'request_path'=>$this->request()['path']]]);
        $result=(new RaiseNowOfflineClient($transport,$this->cache))->request($this->context(),$this->credentials(),$this->request());
        $this->assertSame(['nested'=>['safe'=>true]],$result['data']);$this->assertCount(1,$transport->requests());
    }
    public function test_stale_401_cannot_erase_a_newer_token_and_lock_contention_is_bounded(): void
    {
        $transport=new RaiseNowFixtureTransport([$this->token('fixture-token-new'),$this->response(),$this->response()]);
        $client=new RaiseNowOfflineClient($transport,$this->cache);
        $client->request($this->context(),$this->credentials(),$this->request());
        $key=(new \ReflectionMethod($client,'key'))->invoke($client,$this->context(),$this->credentials());
        (new \ReflectionMethod($client,'invalidate'))->invoke($client,$key,'fixture-token-old');
        $client->request($this->context(),$this->credentials(),$this->request());
        $this->assertCount(3,$transport->requests());
        $lock=$this->cache->getStore()->lock($key.':lock',10);$this->assertTrue($lock->get());
        try {
            try{$client->request($this->context(),$this->credentials(),$this->request());$this->fail('Concurrent refresh accepted');}
            catch(\RuntimeException $e){$this->assertSame('offline_token_refresh_busy',$e->getMessage());}
        } finally {$lock->release();}
        $this->assertCount(3,$transport->requests());
    }
    public function test_get_body_and_non_test_post_are_rejected_and_serialization_is_blocked(): void
    {
        $transport=new RaiseNowFixtureTransport([]);$client=new RaiseNowOfflineClient($transport,$this->cache);
        foreach ([$this->request()+['body'=>['test_mode'=>true]],['method'=>'POST','path'=>'/payments','body'=>['test_mode'=>false]]] as $request) {
            try{$client->request($this->context(),$this->credentials(),$request);$this->fail('Invalid body accepted');}
            catch(\InvalidArgumentException){$this->assertTrue(true);}
        }
        foreach ([$client,$transport] as $object) {
            try{serialize($object);$this->fail('Credential fixture serialization allowed');}
            catch(\LogicException){$this->assertTrue(true);}
        }
        $this->assertCount(0,$transport->requests());
    }

}
