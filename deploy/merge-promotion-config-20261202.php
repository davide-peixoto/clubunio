<?php
// Run only by the sealed owner installer. Never emit secrets or copy DEV configuration.
if(PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['stage','prod'],true))exit(2);
$target=$argv[2];$root=realpath($argv[1]??'');$expected='/home/runcloud/webapps/ClubUnio'.ucfirst($target);
if($root!==$expected)exit(2);
$ids=json_decode($argv[3]??'',true,flags:JSON_THROW_ON_ERROR);
if(!is_array($ids)||!$ids||array_filter($ids,fn($id)=>!is_int($id)||$id<1))exit(2);
require $root.'/vendor/autoload.php';
$app=new Illuminate\Foundation\Application($root);Illuminate\Container\Container::setInstance($app);
Dotenv\Dotenv::createImmutable($root)->safeLoad();
$path=$root.'/bootstrap/cache/config.php';$old=require $path;
if(($old['app']['url']??null)!==['stage'=>'https://stage.clubunio.com','prod'=>'https://app.clubunio.com'][$target]
 ||($old['database']['connections']['clubunio']['database']??null)!=='clubunio_'.$target)exit(2);
$app->instance('config',new Illuminate\Config\Repository($old));
$defaults=[];foreach(glob($root.'/config/*.php')as$file)$defaults[basename($file,'.php')]=(static function(string $configFile){return require $configFile;})($file);
function missingKeys(array $old,array $defaults):array {
 foreach($defaults as$key=>$value){if(!array_key_exists($key,$old))$old[$key]=$value;
  elseif(is_array($old[$key])&&is_array($value)&&!array_is_list($old[$key])&&!array_is_list($value))$old[$key]=missingKeys($old[$key],$value);}
 return $old;
}
$config=missingKeys($old,$defaults);
$protected=['app','database','auth','session','cache','mail','filesystems','services','queue','clubunio','clubunio-integrations','clubunio-mobile-push','clubunio-platform-oidc','clubunio-verein-oidc','clubunio-social'];
foreach($protected as$key)if(array_key_exists($key,$old))$config[$key]=$old[$key];
foreach(['clubunio-representatives','clubunio-chat-groups','clubunio-event-eligibility','clubunio-team-material','automatic_planning']as$key){$config[$key]['enabled']=true;$config[$key]['tenant_ids']=$ids;}
// External writes stay gated; role-MFA activation needs its independent provider proof.
$config['clubunio-contribution-adjustments']['enabled']=$old['clubunio-contribution-adjustments']['enabled']??false;
$config['clubunio-role-mfa']['enabled']=$old['clubunio-role-mfa']['enabled']??false;
$config['clubunio-provisioning']['instance']=$target;
$config['clubunio-monitoring']['enabled']=true;$config['clubunio-monitoring']['environment']=$target;
$config['clubunio-monitoring']['database']='clubunio_'.$target;$config['clubunio-monitoring']['local_source']=$target.'-local';
foreach(['dev','stage','prod']as$env)$config['clubunio-monitoring']['sources'][$env.'-local']['enabled']=$env===$target;
$owned=['CLUBUNIO_REPRESENTATIVES_ENABLED'=>'true','CLUBUNIO_REPRESENTATIVES_TENANT_IDS'=>implode(',',$ids),
 'CLUBUNIO_CHAT_GROUPS_ENABLED'=>'true','CLUBUNIO_CHAT_GROUPS_TENANT_IDS'=>implode(',',$ids),
 'CLUBUNIO_EVENT_ELIGIBILITY_ENABLED'=>'true','CLUBUNIO_EVENT_ELIGIBILITY_TENANTS'=>implode(',',$ids),
 'CLUBUNIO_TEAM_MATERIAL_ENABLED'=>'true','CLUBUNIO_TEAM_MATERIAL_TENANTS'=>implode(',',$ids),
 'CLUBUNIO_AUTOMATIC_PLANNING_ENABLED'=>'true','CLUBUNIO_AUTOMATIC_PLANNING_TENANT_IDS'=>implode(',',$ids),
 'CLUBUNIO_MONITORING_ENABLED'=>'true','CLUBUNIO_MONITORING_ENVIRONMENT'=>$target,'CLUBUNIO_MONITORING_DATABASE'=>'clubunio_'.$target,
 'CLUBUNIO_MONITORING_LOCAL_SOURCE'=>$target.'-local','CLUBUNIO_PROVISIONING_INSTANCE'=>$target];
$envPath=$root.'/.env';$before=file_get_contents($envPath);$newline=str_contains($before,"\r\n")?"\r\n":"\n";
$lines=preg_split('/\r?\n/',$before);$kept=[];
foreach($lines as$line){if(preg_match('/^(?:export\s+)?([A-Z0-9_]+)=/',$line,$match)&&array_key_exists($match[1],$owned))continue;$kept[]=$line;}
while($kept&&end($kept)==='')array_pop($kept);
foreach($owned as$key=>$value)$kept[]=$key.'='.$value;
$environment=implode($newline,$kept).$newline;
foreach($protected as$key)if(array_key_exists($key,$old)&&$config[$key]!==$old[$key])throw new LogicException('Protected configuration drift');
if($path!==$root.'/bootstrap/cache/config.php'||$envPath!==$root.'/.env')throw new LogicException('Configuration target changed');
if(($argv[4]??'')==='--preview-only'){echo json_encode(['target'=>$target,'write_targets_validated'=>true,'protected_sections_preserved'=>true],JSON_THROW_ON_ERROR).PHP_EOL;exit(0);}
if(file_put_contents($envPath,$environment,LOCK_EX)!==strlen($environment))throw new RuntimeException('Environment write failed');
$bytes='<?php return '.var_export($config,true).';'.PHP_EOL;
if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes))throw new RuntimeException('Cache write failed');
echo json_encode(['target'=>$target,'protected_sections_preserved'=>true,'tenant_ids'=>$ids,'feature_defaults_merged'=>true],JSON_THROW_ON_ERROR).PHP_EOL;
