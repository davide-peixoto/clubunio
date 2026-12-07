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
 $assert($row->mode==='simulation'&&$service->readyPayment($tenantId)===null,'ready_connection_needs_explicit_purpose');
 $routing=app(App\ClubUnio\Integrations\PaymentRouting::class);
 $policy=$db->table('clubunio.integration_payment_policies')->where('tenant_id',$tenantId)->where('mode','simulation')->where('purpose','general_invoice')->first();
 $routing->save($actor,$tenantId,['purpose'=>'general_invoice','online_mode'=>'enabled','connection_id'=>(int)$row->id,'revision'=>$policy?->revision??0,'reason'=>'Rollback-only explicit invoice routing acceptance']);
 $assert((int)$service->readyPayment($tenantId,'general_invoice')?->id===(int)$row->id,'scoped_simulation_connection');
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
 $category=$db->table('clubunio.invoice_categories')->where('tenant_id',$tenantId)->where('code','other')->first();
 $categoryId=$category?->id??$db->table('clubunio.invoice_categories')->insertGetId(['tenant_id'=>$tenantId,'code'=>'other','name'=>'Synthetic routing QA','active'=>true]);
 if($category&&!$category->active)$db->table('clubunio.invoice_categories')->where('id',$categoryId)->update(['active'=>true]);
 $status=$db->table('clubunio.invoice_statuses')->where('tenant_id',$tenantId)->where('code','O')->first();
 $statusId=$status?->id??$db->table('clubunio.invoice_statuses')->insertGetId(['tenant_id'=>$tenantId,'code'=>'O','name'=>'Synthetic routing QA','active'=>true]);
 $memberId=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenantId,'first_name'=>'Synthetic','last_name'=>'Integration rollback QA']);
 $invoiceId=$db->table('clubunio.invoices')->insertGetId(['tenant_id'=>$tenantId,'member_id'=>$memberId,'invoice_category_id'=>$categoryId,'status_id'=>$statusId,'active'=>true,'revision'=>1,'tax_mode'=>'exempt']);
 $db->table('clubunio.invoice_lines')->insert(['tenant_id'=>$tenantId,'invoice_id'=>$invoiceId,'active'=>true,'contribution'=>false,'net_amount'=>'25.0000']);
 $scope=['tenant_id'=>$tenantId,'connection_id'=>(int)$row->id,'mode'=>'simulation'];
 app(App\ClubUnio\Integrations\Payments\PaymentIdentityStore::class)->bindAccount($scope,app(App\ClubUnio\Integrations\Payments\PaymentEventFixtures::class)->externalAccount('stripe',$scope));
 $invoice=App\ClubUnio\Models\Invoice::findOrFail($invoiceId);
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
 $identities=app(App\ClubUnio\Integrations\Payments\PaymentIdentityStore::class);
 if($identities->installed()){
  $assert($identities->available(),'payment_foundation_schema_and_flag');
  foreach(['stripe','payrexx'] as $eventProvider){
   $prior=$db->table('clubunio.integration_connections')->where('tenant_id',$tenantId)->where('provider',$eventProvider)->where('mode','simulation')->first();
   $eventConnection=$prior&&$prior->status==='ready'?App\ClubUnio\Integrations\IntegrationConnection::findOrFail($prior->id):$service->save($actor,$tenantId,['provider'=>$eventProvider,'mode'=>'simulation','status'=>'ready','revision'=>$prior?->revision??0,'reason'=>'Rollback-only durable event foundation acceptance']);
   foreach(App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation::SCENARIOS as $scenario){
    $preview=app(App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation::class)->run($actor,$tenantId,$eventProvider,$scenario);
    $expectedState=in_array($scenario,['retry','unmapped'],true)?'pending':'paid';
    $expectedEvent=match($scenario){'retry'=>'retry','unmapped'=>'review',default=>'processed'};
    $assert($preview['simulation']&&$preview['checkout_url']===null&&$preview['payment_state']===$expectedState&&$preview['event_status']===$expectedEvent,'durable_events_'.$eventProvider.'_'.$scenario);
   }
  }
  $eventRow=$db->table('clubunio.integration_payment_events')->where('tenant_id',$tenantId)->where('provider','stripe')->where('status','retry')->orderByDesc('id')->first();
  $assert($eventRow&&!str_contains($eventRow->envelope,'checkout.session')&&!str_contains($eventRow->envelope,'fixture-signing'),'event_evidence_encrypted_and_minimal');
  $reason='Rollback-only authorized durable event recovery';
  app(App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation::class)->replay($actor,$tenantId,(int)$eventRow->id,$reason);
  $code=Illuminate\Support\Facades\Artisan::call('clubunio:payment-events:process',['--tenant'=>(string)$tenantId,'--limit'=>'1']);
  $assert($code===0&&$db->table('clubunio.integration_payment_events')->where('id',$eventRow->id)->value('status')==='processed','audited_replay_and_bounded_native_worker');
  $payments->simulate($invoice);
  $payments->simulate($invoice);
  $assert($db->table('clubunio.integration_payment_transactions')->where('tenant_id',$tenantId)->where('origin','invoice_simulation')->where('reference',$first['reference'])->count()===1,'invoice_attempt_scoped_identity_bridge');
  $account=$db->table('clubunio.integration_payment_accounts')->where('tenant_id',$tenantId)->where('provider','stripe')->first();
  $foreignTenantId=(int)$db->table('clubunio.tenants')->where('id','<>',$tenantId)->orderBy('id')->value('id');
  $prior=$db->table('clubunio.integration_connections')->where('tenant_id',$foreignTenantId)->where('provider','stripe')->where('mode','simulation')->first();
  $foreignConnection=$service->save($actor,$foreignTenantId,['provider'=>'stripe','mode'=>'simulation','status'=>'ready','revision'=>$prior?->revision??0,'reason'=>'Rollback-only merchant identity isolation acceptance']);
  $rejected=false;try{$identities->bindAccount(['tenant_id'=>$foreignTenantId,'connection_id'=>(int)$foreignConnection->id,'mode'=>'simulation'],$account->external_account_id);}catch(LogicException){$rejected=true;}
  $assert($rejected,'native_merchant_identity_cannot_alias_foreign_club');
  $rejected=false;try{$db->transaction(function()use($db,$account,$foreignTenantId){$db->table('clubunio.integration_payment_transactions')->insert(['account_id'=>$account->id,'tenant_id'=>$foreignTenantId,'connection_id'=>$account->connection_id,'provider'=>'stripe','mode'=>'simulation','reference'=>'invalid-foreign-owner','external_checkout_id'=>'cs_test_invalid_fk','amount_minor'=>1000,'currency'=>'CHF','origin'=>'development_fixture']);});}catch(Illuminate\Database\QueryException $error){$rejected=($error->errorInfo[0]??null)==='23503';}
  $assert($rejected,'native_composite_account_ownership_fk');
 }
 $assert(Http::recorded()->isEmpty(),'no_outgoing_http');
 $ok=true;
} finally {$db->rollBack();}
if($db->table('clubunio.integration_connections')->count()!==$countBefore)throw new LogicException('ROLLBACK_PERSISTED_DATA');
$checks[]='rollback_no_persistent_configuration';
echo json_encode(['ok'=>$ok,'rollback'=>true,'checks'=>$checks,'count'=>count($checks)],JSON_THROW_ON_ERROR).PHP_EOL;
