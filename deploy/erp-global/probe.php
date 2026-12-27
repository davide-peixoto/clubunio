<?php
use App\ClubUnio\Http\OwnerDesk;
use App\ClubUnio\Models\Account;
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ensure($ok){if(!$ok) throw new RuntimeException('Owner verification');}
$stage=$argv[1]==='stage';
ensure(app()->environment($stage?'staging':'production'));
$actor=Account::where('username','info@clubunio.com')->firstOrFail();
ensure(OwnerDesk::owner($actor));
ensure(array_keys(trans('global_erp',[],'de'))===array_keys(trans('global_erp',[],'en')));
if($stage){
    ensure(\App\ClubUnio\Http\GlobalErp::site(264,$actor->id)[0]==='https://erp-264-stage.clubunio.com');
    ensure(!\App\ClubUnio\Http\GlobalErp::site(253,$actor->id));
}
if($stage) ensure(!OwnerDesk::owner(Account::findOrFail(20)));
foreach(['layout','erpnext','owner-desk','global-erp'] as $name){
    $path=resource_path('views/clubunio/platform/'.$name.'.blade.php');
    $compiler=app('blade.compiler');
    $compiler->compile($path);
    token_get_all(file_get_contents($compiler->getCompiledPath($path)),TOKEN_PARSE);
}
foreach(['de','en'] as $l) ensure(trans('owner_desk.open',[],$l)!=='owner_desk.open');
$r=Illuminate\Http\Request::create(config('app.url').'/platform/erpnext?owner_desk=1');
ensure(!OwnerDesk::visible($r,$actor));
try{OwnerDesk::open($r,$actor);ensure(false);}
catch(Symfony\Component\HttpKernel\Exception\HttpException $e){ensure($e->getStatusCode()===403);}
$first=OwnerDesk::authorization();
$second=OwnerDesk::authorization();
ensure($first!==$second);
parse_str(parse_url($first,PHP_URL_QUERY),$q);
ensure($q['client_id']===($stage?'clubunio-erp-owner-stage':'clubunio-erp-prod'));
ensure($q['acr_values']==='clubunio-mobile-mfa');
echo json_encode(['status'=>'ok','stage'=>$stage]);
