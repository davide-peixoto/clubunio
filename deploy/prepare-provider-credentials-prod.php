<?php
declare(strict_types=1);
// Root-only, one-time authorised credential transfer. Outputs ciphertext SQL,
// never plaintext credentials. Activation flags, OAuth grants and jobs stay put.
function selectedProviderKey(string $key): bool {
 if(preg_match('/CRON|SYNC_|_ACTIVE$|_ENABLED$|_EXPIRES_AT$/i',$key))return false;
 return in_array($key,['igCode','IglooBodID_1','IglooBodID_2','IglooBodID_3','IglooEmergCode_1','IglooEmergCode_2','IglooEmergCode_3','OPENAI_API_KEY','OPENAI_TRAINING_MODEL','OPENAI_TRAINING_VECTOR_STORE_ID','FCM_PROJECT_ID','FCM_SERVICE_ACCOUNT_JSON','FCM_DEFAULT_ENVIRONMENT','SFV_API_BASE_URL','SFV_APPLICATION_KEY','SFV_APPLICATION_PASS','SFV_CLUB_ID','SFV_LANGUAGE','SFV_SEASON_ID','SFV_SEASON_ID_AUTO'],true)
  ||str_starts_with($key,'BEXIO_')||str_starts_with($key,'META_')||str_starts_with($key,'INSTAGRAM_');
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
try{
 if(PHP_SAPI!=='cli'||!function_exists('posix_geteuid')||posix_geteuid()!==0)throw new LogicException('Root CLI required');
 umask(0077);$home='/root/clubunio-releases/provider-keys-20261202';$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
 Illuminate\Support\Facades\Http::preventStrayRequests();config(['logging.default'=>'null']);
 $db=Illuminate\Support\Facades\DB::connection('clubunio');if($db->getDatabaseName()!=='clubunio_prod')throw new LogicException('Exact PROD required');$db->statement("SET timezone TO 'UTC'");
 $p=json_decode(sodium_crypto_box_seal_open(file_get_contents($home.'/source-v2.sealed'),file_get_contents($home.'/transport.keypair')),true,512,JSON_THROW_ON_ERROR);
 if($p['source']!=='db_acdf8d_mysvs'||$p['tenant']!=='sv-sissach'||time()-strtotime($p['created_at'])>10800)throw new LogicException('Fresh exact source required');
 $tenant=(int)$db->table('clubunio.tenants')->where('slug','sv-sissach')->value('id');if($tenant!==12)throw new LogicException('Exact tenant required');
 $actor=$db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a','a.id','=','p.account_id')->join('clubunio.tenant_audit_actors as t','t.account_id','=','a.id')->where('p.active',true)->where('a.active',true)->where('t.tenant_id',12)->orderBy('a.id')->value('a.id');if(!$actor)throw new LogicException('Audited platform actor required');
 $values=[];foreach($p['rows'] as $r){if(!selectedProviderKey($r['key']))continue;if(isset($values[$r['key']])&&!hash_equals($values[$r['key']],$r['value']))throw new LogicException('Duplicate source conflict');$values[$r['key']]=$r['value'];}
 $values['IGLOOHOME_CLIENT_ID']=$p['environment']['IGLOOHOME_CLIENT_ID'];$values['IGLOOHOME_CLIENT_SECRET']=$values['igCode'];
 foreach(['AZURE_BLOB_ACCOUNT_NAME','AZURE_BLOB_ACCOUNT_KEY'] as $key)$values[$key]=$p['environment'][$key];
 foreach(['IGLOOHOME_CLIENT_ID','IGLOOHOME_CLIENT_SECRET'] as $igkey)if(strlen($values[$igkey])>4096||preg_match('/[\\r\\n]/',$values[$igkey]))throw new LogicException('Invalid Igloo credential format');
 $q=fn(string $v)=>$db->getPdo()->quote($v);$crypt=fn(string $v)=>Illuminate\Support\Facades\Crypt::encryptString($v);
 $sql=["BEGIN; SET LOCAL timezone TO 'UTC';","DO \$\$ BEGIN IF current_database()<>'__CLUBUNIO_REHEARSAL_DATABASE__' THEN RAISE EXCEPTION 'Wrong credential target'; END IF; END \$\$;","SELECT id FROM clubunio.tenants WHERE id=12 FOR UPDATE;"];
 $snap=[];foreach(['tenant_settings','tenant_ai_connections','tenant_storage_profiles'] as $table){$rows=$db->table('clubunio.'.$table)->where('tenant_id',12)->orderBy($table==='tenant_ai_connections'?'tenant_id':'id')->get();$snap[$table]=$rows;
  $digest=$db->selectOne("SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) h FROM clubunio.$table t WHERE tenant_id=12")->h;
  $sql[]="DO \$\$ BEGIN IF (SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) FROM clubunio.$table t WHERE tenant_id=12) <> ".$q($digest)." THEN RAISE EXCEPTION 'Stale credential plan'; END IF; END \$\$;";
 }
 $backup=$crypt(json_encode($snap,JSON_THROW_ON_ERROR));if(file_exists($home.'/before.enc'))throw new LogicException('Existing plan must not be overwritten');file_put_contents($home.'/before.enc',$backup,LOCK_EX);if(Illuminate\Support\Facades\Crypt::decryptString(file_get_contents($home.'/before.enc'))!==json_encode($snap,JSON_THROW_ON_ERROR))throw new LogicException('Backup readback failed');
 $settings=$snap['tenant_settings'];$changed=[];$same=[];$preserved=[];$destinations=[];
 foreach($values as $key=>$value){
  if(strlen($value)>65535||$value==='')throw new LogicException('Invalid source value');
  $target=preg_match('/^BEXIO_(TOKEN|REFRESH_TOKEN)$/',$key)?'LEGACY_'.$key:$key;
  $row=$settings->firstWhere('key',$target);
  if($row&&trim(Illuminate\Support\Facades\Crypt::decryptString($row->encrypted_value))!==''){
   if(hash_equals(Illuminate\Support\Facades\Crypt::decryptString($row->encrypted_value),$value)){$same[]=$target;$destinations[$key]=$target;continue;}
   $preserved[]=$target;$target='LEGACY_'.$key;$row=$settings->firstWhere('key',$target);
   if($row&&trim(Illuminate\Support\Facades\Crypt::decryptString($row->encrypted_value))!=='')throw new LogicException('Existing archived credential differs');
  }
  $cipher=$q($crypt($value));$destinations[$key]=$target;
  if($row){$sql[]="UPDATE clubunio.tenant_settings SET encrypted_value=$cipher,updated_at=now() WHERE tenant_id=12 AND id=".(int)$row->id.";";}
  else{$area=str_starts_with($target,'IGLOOHOME_')?'keybox':(str_starts_with($target,'BEXIO_')?'bexio':'integrations');$sql[]="INSERT INTO clubunio.tenant_settings(tenant_id,area,key,label,value_type,encrypted_value,is_secret,enabled) VALUES(12,".$q($area).",".$q($target).",".$q($target).",'string',$cipher,true,false);";}
  $sql[]="INSERT INTO clubunio.setting_changes(tenant_id,setting_id,actor_id) SELECT 12,id,".(int)$actor." FROM clubunio.tenant_settings WHERE tenant_id=12 AND key=".$q($target).";";$changed[]=$target;
 }
 $ai=$snap['tenant_ai_connections']->first();$key=$values['OPENAI_API_KEY'];$aiChanged=false;
 if($ai&&empty($ai->encrypted_key)){
  if($db->table('clubunio.tenant_ai_connections')->where('tenant_id','<>',12)->where('key_hash',hash('sha256',$key))->exists())throw new LogicException('AI key assigned to another tenant');
  if($ai->enabled||$ai->privacy_reviewed||$ai->verified_fingerprint)throw new LogicException('Unexpected active AI configuration');
  $sql[]="UPDATE clubunio.tenant_ai_connections SET encrypted_key=".$q($crypt($key)).",key_hash=".$q(hash('sha256',$key)).",revision=revision+1,updated_at=now() WHERE tenant_id=12;";$aiChanged=true;
 }
 $account=$values['AZURE_BLOB_ACCOUNT_NAME'];$azureKey=$values['AZURE_BLOB_ACCOUNT_KEY'];if(!preg_match('/^[a-z0-9]{3,24}$/D',$account)||strlen(base64_decode($azureKey,true)?:'')!==64)throw new LogicException('Invalid Azure storage credentials');
 $container='svs-prod-private';$profile=$db->table('clubunio.tenant_storage_profiles')->where('provider','azure')->where('account',$account)->where('container',$container)->first();$azureChanged=false;
 if($profile){if((int)$profile->tenant_id!==12||!hash_equals(Illuminate\Support\Facades\Crypt::decryptString($profile->encrypted_key),$azureKey))throw new LogicException('Existing Azure destination differs');}
 else{$id=(string)Illuminate\Support\Str::uuid();$sql[]="INSERT INTO clubunio.tenant_storage_profiles(id,tenant_id,provider,account,container,encrypted_key,active) VALUES(".$q($id).",12,'azure',".$q($account).",".$q($container).",".$q($crypt($azureKey)).",false);";$azureChanged=true;}
 $audit=json_encode(['operation'=>'authorised_one_time_provider_credentials_20261202','keys'=>$changed,'ai_key_stored'=>$aiChanged,'azure_profile_prepared'=>$azureChanged,'activation_changed'=>false,'secret_values_logged'=>false],JSON_THROW_ON_ERROR);
 $sql[]="INSERT INTO clubunio.object_changes(tenant_id,actor_id,object_type,object_id,before_value,after_value) VALUES(12,".(int)$actor.",'tenant_settings',12,NULL,".$q($audit).");";$sql[]='COMMIT;';
 $copy=implode("\n",$sql)."\n";file_put_contents($home.'/credentials-copy.sql',$copy,LOCK_EX);file_put_contents($home.'/credentials-live.sql',str_replace('__CLUBUNIO_REHEARSAL_DATABASE__','clubunio_prod',$copy),LOCK_EX);
 // Verification data stays encrypted, including native target names.
 file_put_contents($home.'/verification.enc',$crypt(json_encode(['values'=>$values,'destinations'=>$destinations,'enabled_before'=>$settings->mapWithKeys(fn($r)=>[$r->key=>(bool)$r->enabled])->all(),'ai_key'=>$aiChanged,'azure_profile'=>$azureChanged,'azure_container'=>$container],JSON_THROW_ON_ERROR)),LOCK_EX);
 $summary=['status'=>'prepared','settings_to_copy'=>count($changed),'already_matching'=>count($same),'existing_values_preserved'=>$preserved,'native_ai_key'=>$aiChanged,'native_azure_inactive_profile'=>$azureChanged,'new_settings_disabled'=>true,'jobs_changed'=>false,'source_write'=>false];file_put_contents($home.'/plan-summary.json',json_encode($summary,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($summary,JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,get_class($e).'; no source or target secret values logged'.PHP_EOL);exit(1);}
