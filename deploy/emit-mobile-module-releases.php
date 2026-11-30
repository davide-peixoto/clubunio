<?php
// Offline PostgreSQL DDL compiler. Never loads .env or opens a database connection.
use Illuminate\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

if(PHP_SAPI!=='cli'||!in_array($argv[1]??'', ['clubunio_dev','clubunio_stage','clubunio_prod'],true))exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$target=$argv[1];$role=$target.'_app';
$app=new Application(dirname(__DIR__));$app->instance('env','production');
$app->instance('config',new Repository(['database'=>['default'=>'clubunio','connections'=>['clubunio'=>['driver'=>'pgsql','database'=>$target]]]]));
$connection=new PostgresConnection(fn()=>throw new LogicException('Offline compiler cannot connect'),$target,'',['driver'=>'pgsql']);
$manager=new DatabaseManager($app,new ConnectionFactory($app));$manager->extend('pgsql',fn()=>$connection);$app->instance('db',$manager);Facade::setFacadeApplication($app);
$queries=$connection->pretend(fn()=>(require dirname(__DIR__).'/database/clubunio/2026_11_30_010000_mobile_module_releases.php')->up());
echo "BEGIN; SET LOCAL lock_timeout='15s'; SET LOCAL statement_timeout='60s';\n";
echo "DO \$guard\$ BEGIN IF current_database()<>'$target' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Unexpected migration target'; END IF; END \$guard\$;\n";
foreach($queries as $query) {
    if(str_starts_with(strtolower($query['query']),'select'))continue;
    if($query['bindings']!==[])throw new LogicException('Unexpected bound DDL');
    echo str_replace(['clubora.', '"clubora".'],['clubunio.','"clubunio".'],$query['query']).";\n";
}
$mode=$target==='clubunio_prod'?'off':'all';
echo "INSERT INTO clubunio.mobile_module_options(tenant_id,key,name,active,sort_order) SELECT id,'Chat','app-modules.chat',true,0 FROM clubunio.tenants ON CONFLICT DO NOTHING;\n";
echo "INSERT INTO clubunio.mobile_module_releases(tenant_id,module_key,mode,roles,profile_ids,account_ids,revision) SELECT id,'Chat','$mode','[]','[]','[]',1 FROM clubunio.tenants;\n";
echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '2026_11_30_010000_mobile_module_releases',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
echo "GRANT SELECT,INSERT,UPDATE ON clubunio.mobile_module_releases TO $role; GRANT USAGE,SELECT ON SEQUENCE clubunio.mobile_module_releases_id_seq TO $role; COMMIT;\n";
