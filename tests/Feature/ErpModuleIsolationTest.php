<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ErpAccess;
use App\ClubUnio\Services\ErpModuleLicense;
use App\ClubUnio\Services\PlatformAdministrationService;
use App\ClubUnio\Services\PlatformErpSetup;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ErpModuleIsolationTest extends TestCase
{
    private PlatformAdministrationService $platform;
    private Account $owner;
    private Account $clubAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:'],
            'clubunio-verein-oidc.issuer'=>'test',
            'clubunio-verein-oidc.subjects'=>['shared'=>2,'other'=>3,'staff'=>4],
        ]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, active INTEGER, api_only INTEGER);
CREATE TABLE clubora.tenants (id INTEGER PRIMARY KEY, name TEXT,slug TEXT, platform_revision INTEGER,
    erp_module_enabled INTEGER DEFAULT 0,license_plan TEXT,accounting_provider TEXT,updated_at TEXT);
CREATE TABLE clubora.tenant_accounts (id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,role TEXT);
CREATE TABLE clubora.platform_admins (account_id INTEGER PRIMARY KEY,active INTEGER);
CREATE TABLE clubora.platform_changes (actor_id INTEGER,tenant_id INTEGER,action TEXT,details TEXT);
CREATE TABLE clubora.keycloak_account_links (issuer TEXT,subject TEXT,account_id INTEGER);
CREATE TABLE clubora.erp_access (tenant_id INTEGER,account_id INTEGER,membership_id INTEGER,subject TEXT,profile TEXT,
    version INTEGER,erp_state TEXT,kc_state TEXT,updated_at TEXT,module_roles TEXT,primary key(tenant_id,account_id));
CREATE TABLE clubora.erp_access_history (tenant_id INTEGER,account_id INTEGER,actor_id INTEGER,before_role TEXT,after_role TEXT,version INTEGER,created_at TEXT);
CREATE TABLE clubora.platform_erp_setup (tenant_id INTEGER PRIMARY KEY, request_id TEXT UNIQUE, revision INTEGER,
    provider TEXT, step INTEGER, payload TEXT, site TEXT UNIQUE, evidence TEXT, updated_by INTEGER, updated_at TEXT);
INSERT INTO clubora.tenants (id,name,slug,platform_revision,license_plan,accounting_provider)
    VALUES (253,'A','sv-sissach-erpnext-pilot',1,'custom','none'),(264,'B','fc-auenblick-stage',1,'custom','none');
INSERT INTO clubora.accounts VALUES (1,1,0),(2,1,0),(3,1,0),(4,1,0);
INSERT INTO clubora.platform_admins VALUES (1,1);
INSERT INTO clubora.tenant_accounts VALUES (1,253,2,'admin'),(2,264,2,'admin'),(3,264,3,'admin'),(4,253,4,'member');
SQL);
        $this->owner=Account::findOrFail(1);
        $this->clubAdmin=Account::findOrFail(2);
        $this->platform=app(PlatformAdministrationService::class);
    }

    private function license(int $tenant, bool $enabled, int $revision = 1, ?Account $actor = null): void
    {
        $this->platform->change($actor ?? $this->owner, $tenant, [
            'operation'=>'erp-module', 'reason'=>'Synthetic test assignment',
            'revision'=>$revision, 'erp_module_enabled'=>(int)$enabled,
        ]);
    }

    private function denied(callable $action, int $status=403): void
    {
        try {
            $action();
            self::fail('Unexpected access');
        } catch (HttpExceptionInterface $e) {
            self::assertSame($status,$e->getStatusCode());
        }
    }

    public function test_tariff_and_club_admin_cannot_create_or_license_an_erp_site(): void
    {
        self::assertFalse(ErpModuleLicense::enabled(264));
        $wizard=app(PlatformErpSetup::class);
        $this->denied(fn()=>$this->platform->create($this->clubAdmin, []));
        $this->denied(fn()=>$this->license(264,true,1,$this->clubAdmin));
        $this->denied(fn()=>$wizard->advance($this->owner,264,[]));
        $this->denied(fn()=>ErpAccess::change(264,2,2,'none',0,['erp_admin']));
        $this->license(264,true);
        $this->denied(fn()=>$this->license(264,false,1),409);
        $this->denied(fn()=>$wizard->advance($this->clubAdmin,264,[]));
        ErpAccess::change(264,2,2,'none',0,['erp_admin']);
        $this->denied(fn()=>$wizard->advance($this->clubAdmin,264,[],true));
        $input=['revision'=>0,'provider'=>'none','company_abbr'=>'FCB','language'=>'de',
            'street'=>'Test','house_number'=>'1','postal_code'=>'4450','city'=>'Test'];
        $wizard->advance($this->owner,264,$input);
        $this->denied(fn()=>$wizard->advance($this->owner,264,$input),409);
        self::assertSame(1, DB::connection('clubunio')->table('clubora.platform_erp_setup')->count());
        self::assertFalse(ErpModuleLicense::enabled(253));
    }

    public function test_roles_are_isolated_even_when_both_clubs_share_the_same_login(): void
    {
        $this->license(253,true);
        $this->license(264,true);
        ErpAccess::change(253,2,2,'none',0,['sales','purchase']);
        ErpAccess::change(264,3,2,'none',0,['erp_admin']);
        self::assertSame(['sales','purchase'],ErpAccess::selected(ErpAccess::grant(253,2)));
        self::assertSame(['erp_admin'],ErpAccess::selected(ErpAccess::grant(264,2)));
        self::assertSame([],ErpAccess::snapshot(264,true)[0]['roles']);
        $this->denied(fn()=>ErpAccess::change(253,3,2,'none',1,['erp_admin']));
        $this->denied(fn()=>ErpAccess::change(253,2,4,'none',0,['erp_admin']));
        $this->denied(fn()=>ErpAccess::change(264,2,4,'none',0,['sales']),404);
        $this->denied(fn()=>ErpAccess::change(253,2,2,'none',1,['System Manager']));
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('id',2)->update(['role'=>'member']);
        self::assertNull(ErpAccess::grant(264,2));
        self::assertNotNull(ErpAccess::grant(253,2));
    }

    public function test_revocation_is_audited_and_reactivation_never_revives_a_grant(): void
    {
        $this->license(253,true);
        ErpAccess::change(253,2,2,'none',0,['erp_admin']);
        $this->license(253,false,2);
        self::assertNull(ErpAccess::grant(253,2));
        $this->license(253,true,3);
        self::assertNull(ErpAccess::grant(253,2));
        $row=ErpAccess::snapshot(253)[0];
        self::assertSame('none',$row['profile']);
        self::assertSame(2,$row['version']);
        self::assertSame(3,DB::connection('clubunio')->table('clubora.platform_changes')->where('action','tenant.erp-module')->count());
        self::assertSame(1,DB::connection('clubunio')->table('clubora.erp_access_history')->where('after_role','none')->count());
    }
}
