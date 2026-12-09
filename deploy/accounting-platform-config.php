<?php

function accountingReleaseEnvironment(string $env,array $flags): string
{
 $newline=str_contains($env,"\r\n")?"\r\n":"\n";
 foreach($flags as $key=>$value){
  if(!preg_match('/^[A-Z][A-Z0-9_]+$/D',$key)||!is_bool($value))throw new LogicException('Invalid release flag');
  $pattern='/^[ \t]*(?:export[ \t]+)?'.preg_quote($key,'/').'=[^\r\n]*(?=\r?$)/m';
  $count=preg_match_all($pattern,$env);if($count>1)throw new LogicException('Ambiguous release flag');
  $line=$key.'='.($value?'true':'false');
  if($count===1)$env=preg_replace($pattern,$line,$env);
  else $env=rtrim($env,"\r\n").$newline.$line.$newline;
 }
 return $env;
}

// Including this file exposes only the pure transformation for offline tests.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
// Root-only, pinned by the owner installer. Never prints configuration or credentials.
if (PHP_SAPI !== 'cli' || count($argv) !== 4 || !in_array($argv[2], ['prepare','activate'], true)
    || !in_array($argv[3], ['stage','prod'], true) || (function_exists('posix_geteuid') && posix_geteuid() !== 0)) exit(2);
[$script,$root,$phase,$target]=$argv;
if (realpath($root) !== '/home/runcloud/webapps/ClubUnio'.ucfirst($target)) exit(2);
$path=$root.'/bootstrap/cache/config.php';$environment=$root.'/.env';
if (is_link($path)||is_link($environment)||!is_file($path)||!is_file($environment)) exit(2);
$before=require $path;
if (($before['app']['url']??null)!==($target==='prod'?'https://app.clubunio.com':'https://stage.clubunio.com')
    || ($before['database']['connections']['clubunio']['database']??null)!=='clubunio_'.$target) exit(2);
$accounting=$phase==='activate';
$after=$before;
$after['clubunio-integration-platform']=array_replace($before['clubunio-integration-platform']??[],['enabled'=>true]);
if ($target==='prod') $after['clubunio-integration-platform']['development']=false;
$after['clubunio-accounting-framework']=['enabled'=>$accounting];
if ($target==='prod') $after['clubunio-payment-sandbox']=array_replace($before['clubunio-payment-sandbox']??[],['enabled'=>false,'deployment'=>'']);
$env=file_get_contents($environment);
$flags=['CLUBUNIO_INTEGRATION_PLATFORM_ENABLED'=>true,'CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED'=>$accounting];
if($target==='prod')$flags+=['CLUBUNIO_INTEGRATION_PLATFORM_DEVELOPMENT'=>false,'CLUBUNIO_PAYMENT_SANDBOX_ENABLED'=>false];
$env=accountingReleaseEnvironment($env,$flags);
// Both files remain on their existing inode, preserving ownership, mode and ACL.
if(file_put_contents($environment,$env,LOCK_EX)!==strlen($env))exit(4);
$bytes='<?php return '.var_export($after,true).';'.PHP_EOL;
if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes))exit(4);
$actual=require $path;
foreach(['clubunio-integration-platform','clubunio-accounting-framework','clubunio-payment-sandbox'] as $key){unset($before[$key],$actual[$key]);}
if($before!==$actual)exit(5);
echo json_encode(['ok'=>true,'target'=>$target,'phase'=>$phase,'accounting_enabled'=>$accounting],JSON_THROW_ON_ERROR).PHP_EOL;
