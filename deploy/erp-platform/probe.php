<?php
use App\ClubUnio\Http\PlatformErp;
use App\ClubUnio\Models\{Account,Tenant};
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ensure($ok){if (!$ok) throw new RuntimeException('ERP verification');}
$stage=$argv[1]==='stage';
ensure(DB::connection('clubunio')->getDatabaseName()===($stage?'clubunio_stage':'clubunio_prod'));
ensure(in_array(App\ClubUnio\Http\RequirePlatformAdministrator::class,app('router')->getRoutes()->getByName('clubunio.platform.erp-master')->middleware(),true));
$de=require lang_path('de/erp_panel.php');
$en=require lang_path('en/erp_panel.php');
ensure(array_keys($de)===array_keys($en));
foreach($de as $k=>$value){
    preg_match_all('/:\w+/',$value,$one);
    preg_match_all('/:\w+/',$en[$k],$two);
    ensure($one===$two && $en[$k]);
}
foreach(['index','show','erp-launch','erp-master','erp-panel','erp-quick'] as $view){
    $path=resource_path("views/clubunio/platform/$view.blade.php");
    $c=app('blade.compiler');
    $c->compile($path);
    token_get_all(file_get_contents($c->getCompiledPath($path)),TOKEN_PARSE);
}
ensure(!PlatformErp::launchable(0,0));
if($stage){
    $tenant=Tenant::findOrFail(264);
    ensure($tenant->slug==='fc-auenblick-stage');
    $actor=Account::findOrFail(20);
    ensure(PlatformErp::launchable(264,20) && !PlatformErp::launchable(264,177));
    $state=(object)['licensed'=>false,'phase'=>'none'];
    $link=URL::temporarySignedRoute('clubunio.platform.erp-master',now()->addMinutes(10),['id'=>264,'launch'=>20]);
    foreach([$link,str_replace('launch=20','launch=177',$link)] as $url){
        $attempt=Illuminate\Http\Request::create($url);
        $attempt->setLaravelSession(app('session.store'));
        $route=app('router')->getRoutes()->match($attempt);
        $attempt->setRouteResolver(fn()=>$route);
        ensure($attempt->hasValidSignature()===($url===$link));
        try{PlatformErp::handle($attempt,$tenant,$actor,$state);ensure(false);}
        catch(Symfony\Component\HttpKernel\Exception\HttpException $e){ensure($e->getStatusCode()===403);}
    }
    $db=DB::connection('clubunio');
    $db->beginTransaction();
    try {
        $version=$db->table('clubunio.erp_access')->where(['tenant_id'=>264,'account_id'=>20])->value('version');
        $change=Illuminate\Http\Request::create('https://stage.clubunio.com/platform/tenants/264/erp-master','POST',
            ['action'=>'roles','tenant'=>264,'version'=>$version,'account'=>20,'modules'=>['office','sales'],'confirm'=>1]);
        $change->setLaravelSession(app('session.store'));
        ensure(PlatformErp::handle($change,$tenant,$actor,$state)->isRedirect());
        ensure($db->table('clubunio.erp_access')->where(['tenant_id'=>264,'account_id'=>20])->value('module_roles')==='office,sales');
    } finally {
        $db->rollBack();
    }
    ensure(PlatformErp::launchable(264,20));
    $req=Illuminate\Http\Request::create('https://stage.clubunio.com/platform/tenants/264/erp-master');
    view()->share('errors',new Illuminate\Support\ViewErrorBag());
    foreach(['de','en'] as $lang){
        app()->setLocale($lang);
        $html=PlatformErp::handle($req,$tenant,$actor,$state)->getContent();
        ensure(str_contains($html,'launch=20') && str_contains($html,'signature=') && !str_contains($html,'value="request"') && str_contains($html,'value="roles"'));
        $html=PlatformErp::handle($req,$tenant,Account::findOrFail(177),$state)->getContent();
        ensure(!str_contains($html,'launch=') && !str_contains($html,'value="roles"'));
    }
    foreach([[177,264],[20,265],[20,264]] as [$a,$t]){
        $req=Illuminate\Http\Request::create('https://stage.clubunio.com/platform/tenants/264/erp-master','POST',['tenant'=>$t,'action'=>'launch']);
        $req->setLaravelSession(app('session.store'));
        try{PlatformErp::handle($req,$tenant,Account::findOrFail($a),$state);ensure(false);}
        catch(Symfony\Component\HttpKernel\Exception\HttpException $e){ensure($e->getStatusCode()===($t===264?403:409));}
    }
}
echo json_encode(['status'=>'ok','stage'=>$stage,'translations'=>count($de)]);
