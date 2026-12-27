<?php
// Run from the ClubUnio root with the Stage access service installed.
use App\ClubUnio\Services\ErpAccess;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

putenv('APP_ENV=testing');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:'],
    'clubunio-verein-oidc.issuer'=>'test',
    'clubunio-verein-oidc.subjects'=>['a'=>1,'b'=>2,'c'=>3],
]);
DB::purge('clubunio');
$db=DB::connection('clubunio');
$db->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts (id INTEGER, active INTEGER, api_only INTEGER);
CREATE TABLE clubora.tenants (id INTEGER);
CREATE TABLE clubora.tenant_accounts (id INTEGER,tenant_id INTEGER, account_id INTEGER,role TEXT);
CREATE TABLE clubora.keycloak_account_links (issuer TEXT,subject TEXT,account_id INTEGER);
CREATE TABLE clubora.erp_access (tenant_id INTEGER,account_id INTEGER,membership_id INTEGER,subject TEXT,profile TEXT,
    version INTEGER,erp_state TEXT,kc_state TEXT,updated_at TEXT,module_roles TEXT,primary key(tenant_id,account_id));
CREATE TABLE clubora.erp_access_history (tenant_id INTEGER,account_id INTEGER,actor_id INTEGER,before_role TEXT,after_role TEXT,version INTEGER,created_at TEXT);
INSERT INTO clubora.tenants VALUES (253),(254);
ALTER TABLE clubora.tenants ADD COLUMN erp_module_enabled INTEGER DEFAULT 1;
INSERT INTO clubora.accounts VALUES (1,1,0),(2,1,0),(3,1,0);
INSERT INTO clubora.tenant_accounts VALUES (1,253,1,'admin'),(2,253,2,'member'),(3,254,3,'admin');
SQL);
function verify($ok) { if (!$ok) throw new RuntimeException('Access test failed'); }
function denied($status,$action) {
    try { $action(); } catch (HttpException $e) { verify($e->getStatusCode()===$status); return; }
    throw new RuntimeException('Unexpected grant');
}
denied(403,fn()=>ErpAccess::change(253,1,2,'none',0,['erp_admin']));
denied(403,fn()=>ErpAccess::change(253,2,2,'none',0,['sales']));
denied(403,fn()=>ErpAccess::change(253,3,1,'none',0,['erp_admin']));
denied(404,fn()=>ErpAccess::change(253,1,3,'none',0,['sales']));
denied(403,fn()=>ErpAccess::change(253,1,2,'none',0,['System Manager']));
ErpAccess::change(253,1,2,'none',0,['purchase','sales']);
verify(ErpAccess::selected(ErpAccess::grant(253,2))===['sales','purchase']);
verify(ErpAccess::grant(254,2)===null);
denied(409,fn()=>ErpAccess::change(253,1,2,'none',0,['projects']));
ErpAccess::change(253,1,2,'none',1,[]);
verify(ErpAccess::grant(253,2)===null);
ErpAccess::change(253,1,1,'none',0,['erp_admin']);
verify(ErpAccess::selected(ErpAccess::grant(253,1))===['erp_admin']);
$db->table('clubora.tenant_accounts')->where('id',1)->update(['role'=>'member']);
verify(ErpAccess::grant(253,1)===null);
echo "Role checks passed\n";
