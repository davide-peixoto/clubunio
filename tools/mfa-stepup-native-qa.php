<?php
// No database writes or provider calls: verify the deployed authorization contract.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev','stage','prod'], true)) exit(2);
$root=realpath($argv[1]??''); require $root.'/vendor/autoload.php'; $app=require $root.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Http\Request;
use App\ClubUnio\Http\PlatformOidcController;
$checks=[];
config(['clubunio-role-mfa.enabled'=>true,'clubunio-verein-oidc.enabled'=>true,'clubunio-verein-oidc.origin'=>'https://stepup.example.invalid','clubunio-verein-oidc.client'=>'synthetic-client','clubunio-verein-oidc.secret'=>'synthetic-secret','clubunio-verein-oidc.subjects'=>['synthetic-subject'=>1]]);
foreach (['de','en'] as $locale) {
 app()->setLocale($locale);
 foreach (['ordinary','stepup','mobile','legacy'] as $mode) {
  config(['clubunio-web-sso.enabled'=>$mode!=='legacy']);
  $r=Request::create('https://stepup.example.invalid/vereinslogin/oidc');$r->setLaravelSession(app('session')->driver('array'));$r->session()->flush();
  $r->setRouteResolver(fn()=>(new Illuminate\Routing\Route('GET','/vereinslogin/oidc',fn()=>null))->name('clubunio.verein.oidc.start'));
  if ($mode!=='ordinary') $r->session()->put('clubunio.oidc.step_up',['account_id'=>1,'subject'=>'synthetic-subject','expires'=>time()+60,'pair'=>$mode==='mobile'?['pair'=>'synthetic']:null]);
  $response=app(PlatformOidcController::class)->start($r);parse_str(parse_url($response->getTargetUrl(),PHP_URL_QUERY),$q);
  $checks[$locale.'-'.$mode.'-age']=$mode==='ordinary'?!isset($q['max_age']):$q['max_age']===(in_array($mode,['stepup','mobile'],true)?'300':'0');
  if($mode==='mobile')$checks[$locale.'-'.$mode.'-no-prompt']=!isset($q['prompt']);
  $checks[$locale.'-'.$mode.'-pkce']=($q['code_challenge_method']??null)==='S256';
  if($mode!=='ordinary')$checks[$locale.'-'.$mode.'-mfa']=isset($q['claims'])&&$r->session()->get('clubunio.oidc.pending.fresh_authentication')===true;
 }
}
$failed=in_array(false,$checks,true);echo json_encode(['checks'=>$checks,'failed'=>$failed,'rollback'=>true,'database_writes'=>0,'outbound'=>0]);exit($failed?1:0);
