<?php
namespace Tests\Feature;

use App\ClubUnio\Http\SupportCenterController;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\SupportDiagnostics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB,Http};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SupportDiagnosticsTest extends TestCase
{
    protected function setUp(): void {
        parent::setUp();
        Http::preventStrayRequests();
        config(['clubunio-support.enabled'=>true,'clubunio-support.triage_enabled'=>false,
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, display_name text, username text, active boolean, api_only boolean);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text);
CREATE TABLE clubora.tenant_accounts (account_id integer, tenant_id integer, role text);
CREATE TABLE clubora.support_tickets (id text PRIMARY KEY, tenant_id integer, requester_id integer, subject text, status text DEFAULT 'open', audience text);
CREATE TABLE clubora.support_posts (id integer PRIMARY KEY, ticket_id text, author_id integer, body text, internal boolean DEFAULT 0);
CREATE TABLE clubora.support_attachments (id text, post_id integer, filename text, mime text, contents text);
INSERT INTO clubora.accounts VALUES (1,'Synthetic member','synthetic',1,0),(2,'Other member','other',1,0);
INSERT INTO clubora.tenants VALUES (1,'Synthetic club');
INSERT INTO clubora.tenant_accounts VALUES (1,1,'member'),(2,1,'member');
SQL);
        $this->mock(MemberAccessService::class)->shouldReceive('canEnter')->andReturn(true);
    }
    private function payload(): array {
        return ['format'=>'clubunio-support-v1','user'=>['account_id'=>999,'tenant_id'=>999],
            'package'=>'com.clubunio.app','device'=>['platform'=>'ios','model'=>'iPhone'],
            'diagnostics'=>['format'=>'clubunio-personal-diagnostics-v1','app'=>'ClubUnio','version'=>'2.0.0',
                'build'=>'1','exportedAt'=>'2026-11-30T10:00:00Z','events'=>[
                    ['time'=>'2026-11-30T10:00:00Z','route'=>'members','outcome'=>'failed','milliseconds'=>120,'status'=>403,
                        'requestId'=>'58c31320-51fe-4555-b2a0-054e580da003']]]];
    }
    private function supportRequest(string $method,array $body,int $actor=1,bool $mobile=true) {
        $r=Request::create('/support/club/1',$method,$body,[],[],['HTTP_ACCEPT'=>'application/json']);
        $account=Account::findOrFail($actor);
        if($mobile)$r->attributes->set('mobile.actor',$account);
        else $r->setUserResolver(fn()=>$account);
        return app(SupportCenterController::class)($r,1);
    }
    public function test_diagnostics_are_encrypted_and_identity_is_server_bound(): void {
        $res=$this->supportRequest('POST',['operation'=>'create','subject'=>'Synthetic issue','body'=>'Reproduction','diagnostics'=>$this->payload()]);
        $this->assertSame(201,$res->status());
        $file=DB::connection('clubunio')->table('clubora.support_attachments')->first();
        $this->assertStringNotContainsString('iPhone',$file->contents);
        $data=json_decode(Crypt::decryptString($file->contents),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$data['user']['account_id']);
        $this->assertSame(1,$data['user']['tenant_id']);
        $this->assertSame('2.0.0',$data['diagnostics']['version']);
        $ticket=$res->getData(true)['data']['id'];
        $download=$this->supportRequest('GET',['ticket'=>$ticket,'attachment'=>$file->id]);
        $this->assertSame(200,$download->status());
        $this->assertStringContainsString('no-store',$download->headers->get('Cache-Control'));
        try { $this->supportRequest('GET',['ticket'=>$ticket,'attachment'=>$file->id],2);$this->fail('Foreign requester can read diagnostics'); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
        Http::assertNothingSent();
    }
    public function test_opt_out_creates_no_attachment(): void {
        $this->assertSame(201,$this->supportRequest('POST',['operation'=>'create','subject'=>'Synthetic','body'=>'Without logs'])->status());
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.support_attachments')->count());
    }
    public function test_extra_log_fields_are_rejected_before_a_ticket_is_created(): void {
        $input=$this->payload();$input['diagnostics']['events'][0]['body']='must never be accepted';
        try {$this->supportRequest('POST',['operation'=>'create','subject'=>'Synthetic','body'=>'Test','diagnostics'=>$input]);$this->fail('Arbitrary body accepted');}
        catch(ValidationException $e){$this->assertArrayHasKey('diagnostics.events.0',$e->errors());}
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.support_tickets')->count());
    }
    public function test_more_than_the_bounded_buffer_is_rejected(): void {
        $input=$this->payload();$input['diagnostics']['events']=array_fill(0,1001,$input['diagnostics']['events'][0]);
        $this->expectException(ValidationException::class);
        app(SupportDiagnostics::class)->encode($input,Account::findOrFail(1),1);
    }
    public function test_web_cannot_submit_diagnostics(): void {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->supportRequest('POST',['operation'=>'create','subject'=>'Synthetic','body'=>'Test','diagnostics'=>$this->payload()],1,false);
    }
}

