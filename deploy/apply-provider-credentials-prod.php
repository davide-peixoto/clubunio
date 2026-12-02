<?php
declare(strict_types=1);
try {
 $home='/root/clubunio-releases/provider-keys-20261202';$ticket=getenv('CLUBUNIO_SVS_RELEASE_TICKET');if(PHP_SAPI!=='cli'||posix_geteuid()!==0||!$ticket)throw new LogicException('Tested release wrapper required');
 $command=['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',$ticket,'--command-json',json_encode(['/RunCloud/Packages/php83rc/bin/php',...$argv],JSON_THROW_ON_ERROR)];
 $proc=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($proc))throw new LogicException('Ticket check unavailable');$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new LogicException('Release ticket rejected');
 $root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();Illuminate\Support\Facades\Http::preventStrayRequests();config(['logging.default'=>'null']);
 require $home.'/verify.php';$db=Illuminate\Support\Facades\DB::connection('clubunio');if($db->getDatabaseName()!=='clubunio_prod')throw new LogicException('Exact PROD required');
 $sql=file_get_contents($home.'/credentials-live.sql');if(!str_starts_with($sql,'BEGIN; ')||!preg_match('/COMMIT;\s*$/D',$sql))throw new LogicException('Expected sealed transaction');$body=preg_replace('/COMMIT;\s*$/D','',substr($sql,7));
 $result=$db->transaction(function()use($db,$body,$home){$db->unprepared($body);return verifyProviderCredentials($db,Illuminate\Support\Facades\Crypt::getFacadeRoot(),$home);});
 file_put_contents($home.'/applied.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);chmod($home.'/applied.json',0600);echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,get_class($e).'; no credential values logged'.PHP_EOL);exit(1);}
