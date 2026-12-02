<?php
declare(strict_types=1);
try{
 require 'C:/ClubUnio/vendor/autoload.php';
 $home='C:/ClubUnio/storage/app/private/provider-keys-20261202';if(!is_dir($home))mkdir($home,0700);
 $e=Dotenv\Dotenv::parse(file_get_contents('C:/Projects/SVS/backend/application/.env.prod.local'));
 if($e['DB_DBNAME']!=='db_acdf8d_mysvs')throw new LogicException('Wrong source');
 $db=new PDO('sqlsrv:Server='.$e['DB_HOST'].','.($e['DB_PORT']??1433).';Database='.$e['DB_DBNAME'].';Encrypt=yes;TrustServerCertificate=no',$e['DB_USER'],$e['DB_PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 if($db->query('SELECT DB_NAME()')->fetchColumn()!=='db_acdf8d_mysvs'||(int)$db->query('SELECT snapshot_isolation_state FROM sys.databases WHERE name=DB_NAME()')->fetchColumn()!==1)throw new LogicException('Verified source identity required');
 $db->exec('SET TRANSACTION ISOLATION LEVEL SNAPSHOT');$db->beginTransaction();$rows=[];
 foreach(['iniApp','iniBexio','iniWhatsApp'] as $table){foreach($db->query('SELECT ParameterName,ParameterValue,Aktiv FROM dbo.['.$table.']')->fetchAll(PDO::FETCH_ASSOC) as $r){$key=$r['ParameterName'];if(!preg_match('/^(BEXIO_|SFV_|OPENAI_|INSTAGRAM_|META_|FCM_|CHATWOOT_|Igloo|igCode$)/i',$key))continue;if(trim((string)$r['ParameterValue'])==='')continue;$rows[]=['table'=>$table,'key'=>$key,'value'=>(string)$r['ParameterValue'],'active'=>(bool)$r['Aktiv']];}}
 $db->rollBack();$env=[];foreach(['AZURE_BLOB_ACCOUNT_NAME','AZURE_BLOB_ACCOUNT_KEY','SVS_UPLOAD_CONTAINER'] as $key)if(!empty($e[$key]))$env[$key]=$e[$key];
 $controller=file_get_contents('C:/Projects/SVS/backend/application/controllers/BusReservationAppController.php');
 if(!preg_match("/'auth_basic'\\s*=>\\s*\\['([^']+)'/",$controller,$match))throw new LogicException('Igloo client ID unavailable');$env['IGLOOHOME_CLIENT_ID']=$match[1];
 $payload=json_encode(['version'=>1,'source'=>'db_acdf8d_mysvs','tenant'=>'sv-sissach','created_at'=>gmdate('c'),'rows'=>$rows,'environment'=>$env],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 $public=base64_decode(trim(file_get_contents($home.'/public-key.txt')),true);if(strlen($public)!==SODIUM_CRYPTO_BOX_PUBLICKEYBYTES)throw new LogicException('Wrong public key');
 $out=$home.'/source-v2.sealed';if(file_exists($out))throw new LogicException('Fresh payload required');file_put_contents($out,sodium_crypto_box_seal($payload,$public),LOCK_EX);
 echo json_encode(['status'=>'sealed','rows'=>count($rows),'environment_keys'=>array_keys($env)]),PHP_EOL;
}catch(Throwable $ex){fwrite(STDERR,get_class($ex).'; private source values suppressed'.PHP_EOL);exit(1);}
