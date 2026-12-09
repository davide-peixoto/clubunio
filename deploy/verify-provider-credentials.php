<?php
declare(strict_types=1);
function verifyProviderCredentials($db,$crypt,string $home): array {
 $v=json_decode($crypt->decryptString(file_get_contents($home.'/verification.enc')),true,512,JSON_THROW_ON_ERROR);$checked=0;
 foreach($v['destinations'] as $key=>$target){
  $rows=$db->table('clubunio.tenant_settings')->where('tenant_id',12)->where('key',$target)->get();if($rows->count()!==1)throw new LogicException('Ambiguous credential destination');$row=$rows->first();
  if(!hash_equals($v['values'][$key],$crypt->decryptString($row->encrypted_value))||$row->encrypted_value===$v['values'][$key])throw new LogicException('Credential encrypted readback failed');
  $expected=$v['enabled_before'][$target]??false;if((bool)$row->enabled!==$expected)throw new LogicException('Activation changed');++$checked;
 }
 $ai=$db->table('clubunio.tenant_ai_connections')->where('tenant_id',12)->sole();
 if($v['ai_key']&&(!hash_equals($v['values']['OPENAI_API_KEY'],$crypt->decryptString($ai->encrypted_key))||$ai->enabled||$ai->verified_fingerprint))throw new LogicException('Native AI credential mismatch');
 $azure=$db->table('clubunio.tenant_storage_profiles')->where('tenant_id',12)->where('provider','azure')->where('account',$v['values']['AZURE_BLOB_ACCOUNT_NAME'])->where('container',$v['azure_container'])->sole();
 if(!hash_equals($v['values']['AZURE_BLOB_ACCOUNT_KEY'],$crypt->decryptString($azure->encrypted_key))||($v['azure_profile']&&$azure->active))throw new LogicException('Native Azure credential mismatch');
 return ['status'=>'verified','settings_checked'=>$checked,'encrypted_readback'=>true,'activation_unchanged'=>true,'native_openai_key_present'=>(bool)$ai->encrypted_key,'openai_project_present'=>(bool)$ai->project_id,'azure_profile_present'=>true,'azure_profile_active'=>(bool)$azure->active,'provider_calls'=>0];
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
try {
 $target=$argv[1]??'';if(!preg_match('/^clubunio_svs_rehearsal_[a-f0-9]{8}$/D',$target)&&$target!=='clubunio_prod')throw new LogicException('Exact target required');
 $root='/root/clubunio-svs-production/code';require $root.'/tools/svs-lab-autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();config(['logging.default'=>'null']);Illuminate\Support\Facades\Http::preventStrayRequests();
 $private=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.import-target.local'));$crypt=new Illuminate\Encryption\Encrypter(base64_decode(substr($private['APP_KEY'],7),true),'AES-256-CBC');
 $cfg=config('database.connections.clubunio');$cfg['database']=$target;config(['database.connections.provider_verify'=>$cfg]);$db=Illuminate\Support\Facades\DB::connection('provider_verify');if($db->selectOne('select current_database() n')->n!==$target)throw new LogicException('Wrong DB');
 echo json_encode(verifyProviderCredentials($db,$crypt,'/root/clubunio-releases/provider-keys-20261202'),JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,get_class($e).'; credential values suppressed'.PHP_EOL);exit(1);}
