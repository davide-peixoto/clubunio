<?php
/** Standalone independent public reachability collector. Config and spool stay private. */
declare(strict_types=1);

if (PHP_SAPI!=='cli' || !extension_loaded('curl')) exit(2);
$path=$argv[1]??getenv('CLUBUNIO_MONITOR_EXTERNAL_CONFIG');
if (!is_string($path) || !is_file($path) || !is_readable($path) || filesize($path)>8192) exit(2);
try { $config=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR); } catch (Throwable) { exit(2); }
if (!is_array($config)) exit(2);
$targets=[
    'dev-public'=>['https://dev.clubunio.ch/up','https://dev.clubunio.ch/api/platform-monitoring/ingest'],
    'stage-public'=>['https://stage.clubunio.com/up','https://stage.clubunio.com/api/platform-monitoring/ingest'],
    'prod-public'=>['https://clubunio.com/up','https://clubunio.com/api/platform-monitoring/ingest'],
];
$collector=$config['collector']??''; $secret=$config['secret']??''; $spool=$config['spool_dir']??'';
if (!isset($targets[$collector]) || !is_string($secret) || strlen($secret)<32 || !is_string($spool) || !is_dir($spool) || !is_writable($spool) || is_link($spool)) exit(2);
if (PHP_OS_FAMILY!=='Windows' && ((fileperms($path)&0077)!==0 || (fileperms($spool)&0077)!==0)) exit(2);
[$target,$ingest]=$targets[$collector];
// A nonblocking local lock prevents overlapping timer runs and duplicate probes.
$lock=fopen($spool.'/collector.lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit(0);

function publicAddress(string $host): ?string
{
    $records=@dns_get_record($host,DNS_A|DNS_AAAA); $ips=[];
    foreach ($records?:[] as $record) {
        $ip=$record['ip']??$record['ipv6']??null;
        if (!$ip) continue;
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return null;
        if (str_contains($ip,':')) {
            $packed=inet_pton($ip);
            if (!preg_match('/^[23][0-9a-f]{3}:/i',$ip) || substr($packed,0,4)===hex2bin('20010db8')
                || substr($packed,0,4)===hex2bin('20010000') || substr($packed,0,2)===hex2bin('2002')) return null;
        }
        else { $n=unpack('N',inet_pton($ip))[1]; foreach ([[0x64400000,10],[0xC0000000,24],[0xC0000200,24],[0xC6120000,15],[0xC6336400,24],[0xCB007100,24],[0xE0000000,4],[0xF0000000,4]] as [$net,$prefix]) if (($n & (0xFFFFFFFF << (32-$prefix)))===$net) return null; }
        $ips[]=$ip;
    }
    return $ips[0]??null;
}

function request(string $url,?string $body=null,array $headers=[]): array
{
    $host=parse_url($url,PHP_URL_HOST); $ip=publicAddress($host);
    if (!$ip) return ['status'=>0,'latency_ms'=>null];
    $curl=curl_init($url);
    $resolve=$host.':443:'.(str_contains($ip,':')?'['.$ip.']':$ip);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_WRITEFUNCTION=>static fn($handle,$chunk)=>strlen($chunk),CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_RESOLVE=>[$resolve],CURLOPT_HTTPHEADER=>$headers]);
    if ($body!==null) curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body]);
    $ok=curl_exec($curl); $status=$ok===false?0:(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    $latency=$ok===false?null:round((float)curl_getinfo($curl,CURLINFO_TOTAL_TIME)*1000,2);
    curl_close($curl);
    return ['status'=>$status,'latency_ms'=>$latency];
}

$probe=request($target);
$uuid=random_bytes(16); $uuid[6]=chr((ord($uuid[6])&0x0f)|0x40); $uuid[8]=chr((ord($uuid[8])&0x3f)|0x80); $hex=bin2hex($uuid);
$id=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
$sample=['id'=>$id,'observed_at'=>gmdate('c'),'metrics'=>['https_available'=>$probe['status']===200?1:0,'https_latency_ms'=>$probe['latency_ms']]];
$file=$spool.'/'.sprintf('%010d',time()).'-'.$id.'.json';
$oldMask=umask(0077); file_put_contents($file,json_encode($sample,JSON_THROW_ON_ERROR),LOCK_EX); umask($oldMask);
// Up to seven days of observations survive an unreachable application/ingest endpoint.
$files=glob($spool.'/*.json')?:[]; sort($files,SORT_STRING);
$processed=0; $failed=false;
foreach ($files as $file) {
    if (is_link($file) || !is_file($file)) continue;
    if (filemtime($file)<time()-7*86400) { unlink($file); continue; }
    if (++$processed>30) break;
    $body=file_get_contents($file); $timestamp=(string)time();
    $delivery=request($ingest,$body,['Content-Type: application/json','X-ClubUnio-Collector: '.$collector,
        'X-ClubUnio-Timestamp: '.$timestamp,'X-ClubUnio-Signature: '.hash_hmac('sha256',$timestamp."\n".$body,$secret)]);
    if ($delivery['status']>=200 && $delivery['status']<300) unlink($file);
    else { $failed=true; break; }
}
// Numeric fixed diagnostics only; no targets, response bodies or secrets printed.
fwrite(STDOUT,($failed?'MONITOR_SPOOLED':'MONITOR_OK')."\n");
exit($failed?1:0);
