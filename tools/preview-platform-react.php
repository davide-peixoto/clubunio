<?php
// Loopback-only synthetic React preview. No business POSTs, provider calls or real accounts.
require __DIR__.'/preview-platform-owner.php';
config(['clubunio-storage.profiles_enabled'=>false,'clubunio-tenant-ai.enabled'=>false]);
$tenant->forceFill(['facility_planning_mode'=>'neutral','platform_revision'=>1,'license_plan'=>'club','tenant_accounts_count'=>2]);
foreach (['de','en'] as $locale) {
    app()->setLocale($locale);
    $rows=new Illuminate\Pagination\Paginator(collect([$tenant]),30);
    file_put_contents($directory.'/clubs-'.$locale.'.html',view('clubunio.platform.index',[
        'actor'=>$actor,'rows'=>$rows,'q'=>'','metrics'=>[$tenant->id=>['members'=>42,'errors_7'=>2,'last_success'=>now()->toIso8601String()]],
    ])->render());
    file_put_contents($directory.'/club-'.$locale.'.html',view('clubunio.platform.show',[
        'actor'=>$actor,'tenant'=>$tenant,'brand'=>['color'=>'#164b8a','ink'=>'#ffffff','title'=>$tenant->name,'logo'=>asset('brand/blue-v1/clubunio-symbol.svg')],
        'accounts'=>collect(),'migrationRows'=>collect(),'storageProfile'=>null,'storageDestinations'=>collect(),
        'roles'=>collect(),'profiles'=>collect(),'domains'=>collect(),'changes'=>collect(),
        'metrics'=>['members'=>42,'errors_7'=>2],'syncOperations'=>[],
    ])->render());
}
$pages=['dashboard'=>'owner','clubs'=>'','club'=>'tenants/999','onboarding'=>'tenants/999/onboarding','subscription'=>'tenants/999/subscription','operations'=>'operations'];
foreach ($pages as $name=>$path) foreach (['de','en'] as $locale) {
    app()->setLocale($locale);
    $file=$directory.'/'.$name.'-'.$locale.'.html';
    $html=file_get_contents($file);
    $request=Illuminate\Http\Request::create('http://127.0.0.1:8098/platform'.($path!==''?'/'.$path:''));
    $response=app(App\ClubUnio\Http\RenderPlatformReact::class)->handle($request,fn()=>response($html)->header('Content-Type','text/html'));
    file_put_contents($file,$response->getContent());
    $page=app(App\ClubUnio\Services\PlatformReactPresentation::class)->page($html,$request);
    file_put_contents($directory.'/'.$name.'-'.$locale.'.json',json_encode($page,JSON_THROW_ON_ERROR));
}
file_put_contents($directory.'/react-router.php', <<<'PHP'
<?php
if (!in_array($_SERVER['REMOTE_ADDR'],['127.0.0.1','::1'],true)) {http_response_code(403);exit;}
if ($_SERVER['REQUEST_METHOD']!=='GET') {http_response_code(405);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$map=['/platform/owner'=>'dashboard','/platform'=>'clubs','/platform/tenants/999'=>'club','/platform/tenants/999/onboarding'=>'onboarding','/platform/tenants/999/subscription'=>'subscription','/platform/operations'=>'operations'];
$locale=($_GET['preview_locale']??'de')==='en'?'en':'de';
$name=$map[$path]??null;
if($name){
 $json=($_SERVER['HTTP_X_CLUBUNIO_PLATFORM']??'')==='1';
 header('Cache-Control: no-store');
 if($json){
  header('Content-Type: application/json');$page=json_decode(file_get_contents(__DIR__.'/'.$name.'-'.$locale.'.json'),true);
  $page['url']='http://127.0.0.1:8098'.$_SERVER['REQUEST_URI'];echo json_encode($page);return true;
 }
 header('Content-Type: text/html; charset=utf-8');readfile(__DIR__.'/'.$name.'-'.$locale.'.html');return true;
}
return false;
PHP);
echo "Synthetic full React previews ready on loopback /platform paths.\n";
