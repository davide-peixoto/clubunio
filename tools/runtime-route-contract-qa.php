<?php
if(PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['dev','stage','prod'],true))exit(2);
$target=$argv[2];$root=realpath($argv[1]??'');$expected=$target==='dev'?realpath('/var/www/svs-laravel/current'):'/home/runcloud/webapps/ClubUnio'.ucfirst($target);
if(!$root||$root!==$expected)exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_'.$target||$db->selectOne('SELECT current_user AS role')->role!=='clubunio_'.$target.'_app')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$bad=[];$checked=0;
foreach(app('router')->getRoutes()as$route){$action=$route->getActionName();if(!str_starts_with($action,'App\\')||!str_contains($action,'@'))continue;[$class,$method]=explode('@',$action,2);$checked++;if(!class_exists($class)||!method_exists($class,$method))$bad[]=$action;}
echo json_encode(['target'=>$target,'checked'=>$checked,'missing'=>$bad,'mutations'=>0],JSON_THROW_ON_ERROR).PHP_EOL;exit($bad?1:0);
