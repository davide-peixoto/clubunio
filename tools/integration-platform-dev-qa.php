<?php
// DEV-only rollback probe. No payment is sent and no configuration persists.
if (PHP_SAPI !== 'cli' || count($argv)!==2) exit(2);
$root=realpath($argv[1]);if($root!==realpath('/var/www/svs-laravel/current'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Integrations\{IntegrationCatalog,IntegrationConnections};
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
$db=DB::connection('clubunio');
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_dev'||$db->selectOne('SELECT current_user AS name')->name!=='clubunio_dev_app')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();
$checks=[];$ok=false;$countBefore=$db->table('clubunio.integration_connections')->count();$db->beginTransaction();
try {
 $db->statement("SET LOCAL statement_timeout='30s'");
 $assert=function($condition,$label)use(&$checks){if(!$condition)throw new LogicException($label);$checks[]=$label;};
 $service=app(IntegrationConnections::class);
 $assert($service->available()&&$service->installed(),'feature_enabled_and_schema_present');
 $assert(count(app(IntegrationCatalog::class)->all())===7,'seven_provider_catalog');
 config(['clubunio-integration-platform.enabled'=>false]);$assert(!$service->available()&&$service->readyPayment(1)===null,'disabled_flag_denies');config(['clubunio-integration-platform.enabled'=>true]);
 $actorId=$db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a','a.id','=','p.account_id')->where('p.active',true)->where('a.active',true)->where('a.api_only',false)->value('a.id');
 $actor=Account::findOrFail($actorId);$tenantId=(int)$db->table('clubunio.tenants')->orderBy('id')->value('id');
 $existing=$db->table('clubunio.integration_connections')->where('tenant_id',$tenantId)->where('provider','stripe')->where('mode','simulation')->first();
 $row=$service->save($actor,$tenantId,['provider'=>'stripe','mode'=>'simulation','status'=>'ready','revision'=>$existing?->revision??0,'reason'=>'Rollback-only DEV integration acceptance']);
 $assert($row->mode==='simulation'&&$service->readyPayment($tenantId)!==null,'scoped_simulation_connection');
 $provider=app(App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry::class);
 $result=$provider->simulateCheckout('stripe',['mode'=>'simulation','tenant_id'=>$tenantId,'connection_id'=>(int)$row->id,'invoice_id'=>1,'amount_minor'=>2500,'currency'=>'CHF','reference'=>'dev-rollback-probe']);
 $assert($result['checkout_url']===null&&$result['simulation']===true,'simulation_has_no_checkout_transport');
 $assert($db->table('clubunio.integration_connections')->where('id',$row->id)->value('status')==='ready','connection_write_verified');
 $foreignTenant=(int)$db->table('clubunio.tenants')->max('id')+1;
 $assert($service->readyPayment($foreignTenant)===null,'foreign_tenant_connection_not_resolved');
 $raiseContext=['mode'=>'simulation','tenant_id'=>$tenantId,'connection_id'=>(int)$row->id,'invoice_id'=>1,'amount_minor'=>2500,'currency'=>'CHF','reference'=>'dev-rollback-probe'];
 $raise=$provider->simulateIncoming('raisenow',$raiseContext);
 $assert($raise['contract_status']==='offline_fixture'&&$raise['checkout_url']===null&&$raise['request']['method']==='GET','raisenow_documented_incoming_read');
 $assert(!in_array('simulation.checkout',$provider->capabilities('raisenow'),true)&&in_array('simulation.payment.initialize',$provider->capabilities('raisenow'),true),'raisenow_initialization_is_separate_capability');
 $checkoutRejected=false;try{$provider->simulateCheckout('raisenow',$raiseContext);}catch(LogicException){$checkoutRejected=true;}
 $assert($checkoutRejected,'raisenow_checkout_call_rejected');
 $pending=$provider->simulateSnapshot('raisenow',$raiseContext,$raise['response']);
 $assert($pending['status']==='pending','raisenow_pending_not_paid');
 $snapshot=$raise['response'];$snapshot['last_status']='succeeded';
 $paid=$provider->simulateSnapshot('raisenow',$raiseContext,$snapshot);
 $assert($paid['status']==='paid'&&$paid['amount_minor']===2500,'raisenow_succeeded_fixture_normalized');
 $snapshot['account_uuid']='foreign-account';$rejected=false;
 try{$provider->simulateSnapshot('raisenow',$raiseContext,$snapshot);}catch(InvalidArgumentException){$rejected=true;}
 $assert($rejected,'raisenow_foreign_account_rejected');
 $verifier=app(App\ClubUnio\Integrations\Payments\PaymentWebhookVerifier::class);
 $raw='{"event":"synthetic"}';$secret='synthetic-probe-only';$signature=base64_encode(hash_hmac('sha512',$raw,$secret,true));
 $assert($verifier->raisenow($raw,$signature,$secret)&&!$verifier->raisenow($raw.'x',$signature,$secret),'raisenow_sha512_signature_and_tampering');
 $db->table('clubunio.platform_admins')->where('account_id',$actor->id)->update(['active'=>false]);
 $denied=false;try{$service->save($actor,$tenantId,['provider'=>'stripe','mode'=>'simulation','status'=>'disabled','revision'=>$row->revision,'reason'=>'Rollback-only revoked actor check']);}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$denied=$e->getStatusCode()===403;}
 $assert($denied,'revoked_platform_actor_denied');
 $db->table('clubunio.platform_admins')->where('account_id',$actor->id)->update(['active'=>true]);
 $app->instance(App\ClubUnio\Services\InvoiceTaxService::class,new class extends App\ClubUnio\Services\InvoiceTaxService {
  public function summary(App\ClubUnio\Models\Invoice $invoice,bool $strict=false):array{return ['total_cents'=>2500];}
 });
 $invoice=new App\ClubUnio\Models\Invoice;$invoice->forceFill(['id'=>922337200,'tenant_id'=>$tenantId,'active'=>true,'revision'=>1,'workflow_status_id'=>null,'bexio_invoice_id'=>null]);
 $status=new class extends Illuminate\Database\Eloquent\Model {};$status->forceFill(['tenant_id'=>$tenantId,'code'=>'O']);
 $invoice->setRelation('status',$status)->setRelation('bexioBalance',null)->setRelation('workflowStatus',null);
 $attributes=$invoice->getAttributes();$payments=app(App\ClubUnio\Integrations\InvoicePaymentService::class);
 $first=$payments->simulate($invoice);$second=$payments->simulate($invoice);
 $assert($first['reference']===$second['reference']&&$first['checkout_url']===null,'mobile_simulation_stable_without_transport');
 $assert($attributes===$invoice->getAttributes(),'invoice_unchanged');
 if($db->getSchemaBuilder()->hasTable('clubunio.integration_payment_attempts')){
  $assert($db->table('clubunio.integration_payment_attempts')->where('tenant_id',$tenantId)->where('reference',$first['reference'])->count()===1,'durable_attempt_idempotency');
 }
 $offlineContext=['mode'=>'simulation','tenant_id'=>$tenantId,'connection_id'=>(int)$row->id,'credential_version'=>1];
 $offlineCredentials=['client_id'=>'fixture-client-native-probe','client_secret'=>'fixture-secret-native-probe'];
 $tokenFixture=['status'=>200,'json'=>['token_type'=>'Bearer','access_token'=>'fixture-token-native-probe','expires_in'=>3600]];
 $readRequest=['method'=>'GET','path'=>'/payments/12345678-1234-4234-8234-123456789abc'];
 $fixtureResponse=['status'=>200,'json'=>['last_status'=>'pending']];
 $offlineTransport=new App\ClubUnio\Integrations\Payments\RaiseNowFixtureTransport([$tokenFixture,$fixtureResponse,$fixtureResponse]);
 $offlineCache=new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore);
 $offlineClient=new App\ClubUnio\Integrations\Payments\RaiseNowOfflineClient($offlineTransport,$offlineCache);
 $offlineClient->request($offlineContext,$offlineCredentials,$readRequest);$offlineClient->request($offlineContext,$offlineCredentials,$readRequest);
 $recorded=$offlineTransport->requests();
 $assert(count($recorded)===3&&$recorded[0]['path']==='/oauth2/token'&&$recorded[1]['gzip']&&$recorded[1]['authorization_hash']===$recorded[2]['authorization_hash'],'raisenow_cached_token_and_gzip');
 $assert(!str_contains(serialize($offlineCache->getStore()),'fixture-token-native-probe'),'raisenow_cached_token_encrypted');
 $offlineTransport=new App\ClubUnio\Integrations\Payments\RaiseNowFixtureTransport([$tokenFixture,['status'=>401,'json'=>[]],$tokenFixture,['status'=>401,'json'=>[]]]);
 $offlineClient=new App\ClubUnio\Integrations\Payments\RaiseNowOfflineClient($offlineTransport,new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore));
 $offlineResult=$offlineClient->request($offlineContext,$offlineCredentials,$readRequest);
 $assert($offlineResult['status_code']===401&&count($offlineTransport->requests())===4,'raisenow_safe_get_401_refresh_once');
 $offlineTransport=new App\ClubUnio\Integrations\Payments\RaiseNowFixtureTransport([$tokenFixture,['status'=>401,'json'=>[]]]);
 $offlineClient=new App\ClubUnio\Integrations\Payments\RaiseNowOfflineClient($offlineTransport,new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore));
 $offlineResult=$offlineClient->request($offlineContext,$offlineCredentials,['method'=>'POST','path'=>'/payments','body'=>['test_mode'=>true]]);
 $assert($offlineResult['status_code']===401&&count($offlineTransport->requests())===2,'raisenow_post_never_retried');
 $raiseConnection=$db->table('clubunio.integration_connections')->where('tenant_id',$tenantId)->where('provider','raisenow')->where('mode','simulation')->first();
 $service->save($actor,$tenantId,['provider'=>'raisenow','mode'=>'simulation','status'=>'ready','revision'=>$raiseConnection?->revision??0,'reason'=>'Rollback-only RaiseNow initialization acceptance']);
 $app->instance('cache.store',new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore));
 foreach(['pending','redirect','succeeded','failed'] as $scenario){
  $preview=app(App\ClubUnio\Integrations\Payments\RaiseNowDevelopmentSimulation::class)->run($actor,$tenantId,$scenario);
  $assert($preview['simulation']===true&&$preview['checkout_url']===null&&$preview['amount_minor']===1000&&$preview['scenario']===$scenario,'raisenow_central_preview_'.$scenario);
 }
 $saferConnection=$db->table('clubunio.integration_connections')->where('tenant_id',$tenantId)->where('provider','saferpay')->where('mode','simulation')->first();
 $saferRow=$service->save($actor,$tenantId,['provider'=>'saferpay','mode'=>'simulation','status'=>'ready','revision'=>$saferConnection?->revision??0,'reason'=>'Rollback-only Saferpay lifecycle acceptance']);
 foreach(App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation::SCENARIOS as $scenario){
  $preview=app(App\ClubUnio\Integrations\Payments\SaferpayDevelopmentSimulation::class)->run($actor,$tenantId,$scenario);
  $assert($preview['simulation']===true&&$preview['checkout_url']===null&&$preview['amount_minor']===1000&&$preview['scenario']===$scenario,'saferpay_central_preview_'.$scenario);
 }
 $saferContext=['mode'=>'simulation','tenant_id'=>$tenantId,'connection_id'=>(int)$saferRow->id,'invoice_id'=>1,'amount_minor'=>2500,'currency'=>'CHF','reference'=>'cu-'.str_repeat('a',64)];
 $safer=$provider->simulateCheckout('saferpay',$saferContext);
 $assert(is_array($safer['request']['body']['ReturnUrl'])&&strlen($safer['request']['body']['Payment']['OrderId'])<=50,'saferpay_return_object_and_short_order_id');
 $safeSnapshot=$provider->simulateSnapshot('saferpay',$saferContext,$safer['response']);
 $assert($safeSnapshot['reference']===$saferContext['reference']&&$safeSnapshot['status']==='pending','saferpay_full_reference_resolved_and_authorization_pending');
 $foreign=$saferContext;$foreign['connection_id']++;$rejected=false;
 try{$provider->simulateSnapshot('saferpay',$foreign,$safer['response']);}catch(InvalidArgumentException){$rejected=true;}
 $assert($rejected,'saferpay_foreign_connection_rejected');
 $refundSnapshot=$safer['response'];$refundSnapshot['Transaction']['Type']='REFUND';$refundSnapshot['Transaction']['Status']='CAPTURED';$rejected=false;
 try{$provider->simulateSnapshot('saferpay',$saferContext,$refundSnapshot);}catch(InvalidArgumentException){$rejected=true;}
 $assert($rejected,'saferpay_captured_refund_not_invoice_payment');
 $assert(Http::recorded()->isEmpty(),'no_outgoing_http');
 $ok=true;
} finally {$db->rollBack();}
if($db->table('clubunio.integration_connections')->count()!==$countBefore)throw new LogicException('ROLLBACK_PERSISTED_DATA');
$checks[]='rollback_no_persistent_configuration';
echo json_encode(['ok'=>$ok,'rollback'=>true,'checks'=>$checks,'count'=>count($checks)],JSON_THROW_ON_ERROR).PHP_EOL;
