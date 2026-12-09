<?php

// Synthetic, rollback-only native PostgreSQL acceptance. Never sends provider requests.
if (PHP_SAPI !== 'cli' || count($argv) !== 3 || !in_array($argv[2], ['stage', 'prod'], true)) exit(2);
$root = realpath($argv[1]); $target = $argv[2];
if ($root !== '/home/runcloud/webapps/ClubUnio'.ucfirst($target)) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Integrations\Accounting\AccountingFrameworkGate;
use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate;
use App\ClubUnio\Models\{Account, Setting, Tenant};
use App\ClubUnio\Services\{BexioConnectionService, BexioOidcClient};
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_'.$target.'_app') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
$checks=[]; $failed=[]; $rollback=false; $phase='preflight'; $counts=[];
$assert=function(bool $ok,string $label)use(&$checks,&$failed):void{if(!$ok){$failed[]=$label;throw new LogicException('accounting_native_assertion_failed');}$checks[]=$label;};
$tables=['tenants','tenant_settings','integration_connections','platform_changes'];
try {
 $assert(!app()->environment('local','testing'), 'native_runtime_not_test_override');
 $assert(app(IntegrationConnections::class)->available(), 'platform_enabled');
 $assert(app(AccountingFrameworkGate::class)->enabled(), 'accounting_framework_enabled');
 if($target==='prod') {
  $assert(!app(IntegrationConnections::class)->simulationsAvailable(), 'prod_simulation_closed');
  $assert(!app(SandboxGate::class)->enabled(), 'prod_payment_sandbox_closed');
 }
 foreach($tables as $table)$counts[$table]=$db->table('clubunio.'.$table)->count();
 $db->listen(function($event):void{
  if($event->connectionName!=='clubunio')return;
  if(preg_match('/\A\s*(?:insert\s+into|update|delete\s+from)\s+["\x60]?clubunio["\x60]?\.["\x60]?([a-z_]+)/i',$event->sql,$match)
   && !in_array($match[1],['tenants','tenant_settings','integration_connections','platform_changes'],true)){
   throw new LogicException('accounting_qa_unexpected_write');
  }
 });
 $db->beginTransaction(); $db->statement("SET LOCAL statement_timeout='30s'");
 $db->statement("SET LOCAL lock_timeout='5s'");
 $actorId=$db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a','a.id','=','p.account_id')
  ->where('p.active',true)->where('a.active',true)->where('a.api_only',false)->value('a.id');
 $assert($actorId!==null,'active_platform_actor_available');$actor=Account::findOrFail($actorId);
 $tenant=Tenant::findOrFail($db->table('clubunio.tenants')->insertGetId(['name'=>'Accounting rollback QA','slug'=>'accounting-qa-'.bin2hex(random_bytes(8)),'accounting_provider'=>'bexio']));
 $foreign=Tenant::findOrFail($db->table('clubunio.tenants')->insertGetId(['name'=>'Accounting foreign QA','slug'=>'accounting-qa-foreign-'.bin2hex(random_bytes(8)),'accounting_provider'=>'bexio']));
 $fixture=function(string $key,string $value)use($tenant):Setting {
  $s=new Setting;$s->forceFill(['tenant_id'=>$tenant->id,'area'=>'bexio','key'=>$key,'label'=>'QA','value_type'=>'string','is_secret'=>true,'enabled'=>true,'encrypted_value'=>Crypt::encryptString($value)])->save();return $s;
 };
 $fixture('BEXIO_CLIENT_ID','qa-client');$fixture('BEXIO_CLIENT_SECRET',bin2hex(random_bytes(24)));$fixture('BEXIO_AUTHORIZE_SCOPES','kb_invoice_show');
 $legacy=app(BexioConnectionService::class);$config=$legacy->configuration($tenant);
 $data=['access_token'=>bin2hex(random_bytes(24)),'refresh_token'=>bin2hex(random_bytes(24)),
  'expires_at'=>time()+3600,'fingerprint'=>$config['fingerprint'],'connected_by'=>(int)$actor->id,'connected_at'=>now()->toIso8601String()];
 $source=$fixture(BexioConnectionService::CONNECTION_KEY,json_encode($data,JSON_THROW_ON_ERROR));
 $cipher=$source->encrypted_value;$sourceId=$source->id;
 $phase='adoption';$service=app(AccountingConnections::class);
 $service->adopt($actor,(int)$tenant->id,'Native rollback acceptance adoption');
 $binding=IntegrationConnection::where('tenant_id',$tenant->id)->where('provider','bexio')->where('mode','accounting')->sole();
 $assert($binding->credentials===null,'no_duplicate_credentials');
 $assert($source->fresh()->encrypted_value===$cipher,'canonical_ciphertext_unchanged_by_adoption');
 $assert((int)$source->fresh()->id===(int)$sourceId,'canonical_setting_identity_preserved');
 $assert($service->assertBound($tenant,'bexio')!==null,'adopted_canonical_binding_valid');
 $revision=$binding->revision;$audits=$db->table('clubunio.platform_changes')->count();
 $service->adopt($actor,(int)$tenant->id,'Native rollback acceptance repeat');
 $assert($binding->fresh()->revision===$revision,'adoption_repeat_no_revision');
 $assert($db->table('clubunio.platform_changes')->count()===$audits,'adoption_repeat_no_audit_spam');
 $assert(IntegrationConnection::where('tenant_id',$tenant->id)->where('mode','accounting')->count()===1,'adoption_repeat_single_row');
 $assert($legacy->accessToken($tenant)===$data['access_token'],'existing_access_token_reused');
 $foreignDenied=false;try{$service->assertBound($foreign,'bexio');}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error){$foreignDenied=$error->getStatusCode()===409;}
 $assert($foreignDenied,'foreign_tenant_cannot_use_binding');
 $phase='synthetic_rotation';$rotated=bin2hex(random_bytes(24));
 Http::fake([BexioOidcClient::TOKEN_ENDPOINT=>Http::response(['access_token'=>$rotated,'refresh_token'=>bin2hex(random_bytes(24)),'expires_in'=>3600,'token_type'=>'bearer'],200)]);
 $data['expires_at']=time()-1;$source->encrypted_value=Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR));$source->save();
 $assert($legacy->accessToken($tenant)===$rotated,'canonical_refresh_works');
 $assert($service->assertBound($tenant,'bexio')!==null,'rotation_preserves_framework_binding');
 $assert($binding->fresh()->revision===$revision,'rotation_does_not_rewrite_binding');
 $render=json_encode($service->configuration((int)$tenant->id),JSON_THROW_ON_ERROR);
 $assert(!str_contains($render,$rotated)&&!str_contains($render,$data['refresh_token']),'configuration_hides_tokens');
 $refreshed=$source->fresh()->encrypted_value;
 $binding->forceFill(['status'=>'disabled','revision'=>$revision+1])->save();
 $assert($source->fresh()->encrypted_value===$refreshed,'reference_rollback_preserves_rotated_tokens');
 $phase='rollback';$db->rollBack();$rollback=true;
 foreach($counts as $table=>$count)$assert($db->table('clubunio.'.$table)->count()===$count,'rollback_preserves_'.$table);
 $result=['ok'=>true,'target'=>$target,'count'=>count($checks),'checks'=>$checks,'failed'=>[],'rollback'=>$rollback,'real_provider_requests'=>0,'financial_writes'=>0];
} catch(Throwable $error) {
 while($db->transactionLevel()>0)$db->rollBack();$rollback=true;
 $result=['ok'=>false,'target'=>$target,'count'=>count($checks),'checks'=>$checks,'failed'=>$failed,'rollback'=>$rollback,'phase'=>$phase,'error_type'=>get_class($error)];
}
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
exit($result['ok']?0:1);
