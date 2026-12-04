<?php
// Read-only native transport interlock checks. No message, account, HTTP or queue writes.
if (PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['dev','stage','prod'],true)) exit(2);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/bootstrap/app.php'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Services\{MessageDeliveryGate,KeycloakMigrationGateway,CampaignMailQueue,TestOutboxDispatcher};
use App\ClubUnio\Mobile\{MobilePushFcm,MobilePushEnvelope,MobilePushOutbox,MobilePushReady};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Carbon;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;
$env=$argv[2];$db=DB::connection('clubunio');if($db->getDatabaseName()!=='clubunio_'.$env||$db->selectOne('select current_user as r')->r!=='clubunio_'.$env.'_app')exit(2);
$count=0;$ok=function($v)use(&$count){if(!$v)throw new LogicException('Native messaging interlock assertion failed');$count++;};
Http::preventStrayRequests();Http::fake();$gate=app(MessageDeliveryGate::class);$saved=config('clubunio-message-delivery');
try{
 $ok(!$gate->allowed());
 foreach(['smtp','clubunio_marketing','clubunio_identity','ondemand']as$name){
  config(['mail.mailers.'.$name.'.transport'=>'smtp']);
  $ok($gate->handle(new MessageSending((new Email)->from('sender@example.invalid')->to('recipient@example.invalid')->subject('Synthetic no-delivery probe'),['mailer'=>$name]))===false);
 }
 $ok(app(TestOutboxDispatcher::class)->dispatch('registration_events')===['accepted'=>0,'failed'=>0]);
 $ok(!app(CampaignMailQueue::class)->enabled());$ok(!app(MobilePushReady::class)->available());$ok(!app(MobilePushOutbox::class)->deliverOne());
 $ok(app(MobilePushFcm::class)->send([],'invalid',new MobilePushEnvelope(1,1,'planning',1,'00000000-0000-4000-8000-000000000001'))===['state'=>'attention','code'=>'prelaunch_held']);
 $gateway=app(KeycloakMigrationGateway::class);
 foreach(['invite','inviteApplicant']as$m){
  if(!method_exists($gateway,$m)){$ok(true);continue;}
  try{if($m==='invite')$gateway->invite('synthetic','recipient@example.invalid');else$gateway->inviteApplicant('synthetic','recipient@example.invalid','de');throw new LogicException('Gateway not blocked');}
  catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===423);}
 }
 $ok(app(\App\ClubUnio\Wallet\MemberWalletService::class)->refreshAndNotify()===['refreshed'=>0,'sent'=>0,'failed'=>0,'configured'=>false,'held'=>true]);
 try{app(\App\ClubUnio\Wallet\AppleWalletPush::class)->send('invalid','invalid');throw new LogicException('APNs not blocked');}
 catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===423);}
 $meta=app(\App\ClubUnio\Services\SocialMetaTestPublisher::class);$ok($meta->target(1,'facebook','https://dev.clubunio.ch')===null);
 try{$meta->deliver(1,(object)['caption'=>'Synthetic'],'facebook',['id'=>'123456789','token'=>'synthetic']);throw new LogicException('Meta not blocked');}
 catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===423);}
 $ok(Http::recorded()->isEmpty());
 config(['clubunio-message-delivery.enabled'=>true,'clubunio-message-delivery.not_before'=>'2026-12-10T00:00:00+01:00']);
 Carbon::setTestNow('2026-12-09T22:59:59Z');$ok(!$gate->allowed());
 Carbon::setTestNow('2026-12-09T23:00:00Z');$ok($gate->allowed());
 config(['clubunio-message-delivery.enabled'=>false]);Carbon::setTestNow('2026-12-11T12:00:00Z');$ok(!$gate->allowed());
 foreach(['de','en']as$l){$ok(trans('message_delivery.held',[],$l)!=='message_delivery.held');}
 echo json_encode(['target'=>$env,'checks'=>$count,'failed'=>false,'read_only'=>true,'outbound'=>0]).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'checks'=>$count]).PHP_EOL);exit(1);}
finally{Carbon::setTestNow();config(['clubunio-message-delivery'=>$saved]);}
