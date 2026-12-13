<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ErpNextManagedSiteTest extends TestCase
{
    private const SITE_A = '88d50d42-d9c1-4c62-9905-314e0c3f4675';

    private const SITE_B = 'b1b21d2c-48e0-4dda-ac71-cac6bbbaaef1';

    private const ISSUER = 'https://identity.example.test/realms/dev';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://dev.clubunio.ch',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-erpnext-sites.enabled' => true,
            'clubunio-verein-oidc.issuer' => self::ISSUER,
        ]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("
            ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.tenants (id INTEGER PRIMARY KEY, slug TEXT, active BOOLEAN, accounting_provider TEXT);
            CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN);
            CREATE TABLE clubora.tenant_accounts (account_id INTEGER, tenant_id INTEGER, role TEXT);
            CREATE TABLE clubora.keycloak_account_links (issuer TEXT, subject TEXT, account_id INTEGER);
            CREATE TABLE clubora.erpnext_sites (id TEXT PRIMARY KEY, tenant_id INTEGER, origin TEXT, state TEXT, authorization_hash TEXT);
            INSERT INTO clubora.tenants VALUES (1,'club-a',1,'erpnext'),(2,'club-b',1,'erpnext');
            INSERT INTO clubora.accounts VALUES (1,1,0),(2,1,0),(3,1,1);
            INSERT INTO clubora.tenant_accounts VALUES (1,1,'office'),(2,2,'admin'),(3,1,'admin');
        ");
        foreach ([1 => 'office-a', 2 => 'admin-b', 3 => 'machine-a'] as $id => $subject) {
            DB::connection('clubunio')->table('clubora.keycloak_account_links')->insert([
                'issuer' => self::ISSUER, 'subject' => $subject, 'account_id' => $id,
            ]);
        }
        foreach ([1 => self::SITE_A, 2 => self::SITE_B] as $tenant => $site) {
            DB::connection('clubunio')->table('clubora.erpnext_sites')->insert([
                'id' => $site, 'tenant_id' => $tenant, 'origin' => ErpNextSites::origin($site), 'state' => 'active',
                'authorization_hash' => hash('sha256', str_repeat((string) $tenant, 64)),
            ]);
        }
    }

    public function test_authorization_rechecks_current_membership_and_rejects_other_site_secrets(): void
    {
        $this->check(self::SITE_A, '1', 'office-a')->assertOk()->assertExactJson(['account_id' => 1, 'role' => 'office']);
        $this->check(self::SITE_B, '2', 'admin-b')->assertOk()->assertJsonPath('role', 'admin');
        $this->check(self::SITE_B, '1', 'admin-b')->assertUnauthorized();
        $this->check(self::SITE_B, '2', 'office-a')->assertForbidden();
        $this->check(self::SITE_A, '1', 'machine-a')->assertForbidden();
        $this->check(self::SITE_A, '1', 'office-a', 'https://other.example.test')->assertForbidden();

        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'member']);
        $this->check(self::SITE_A, '1', 'office-a')->assertForbidden();
    }

    public function test_open_redirect_ignores_supplied_target_and_is_unavailable_outside_dev(): void
    {
        $this->withoutMiddleware([
            \App\ClubUnio\Http\RequireStrongWebSession::class,
            \App\ClubUnio\Http\ImpersonationMiddleware::class,
            \App\ClubUnio\Http\OwnerSupportMiddleware::class,
            \App\ClubUnio\Http\RenderPlatformReact::class,
        ]);
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        $this->get('/clubunio-erpnext-site/club-a/open?next=https://elsewhere.example.test')
            ->assertRedirect(ErpNextSites::origin(self::SITE_A).'/api/method/clubunio_accounting.sso.start');
        $this->get('/clubunio-erpnext-site/club-b/open')->assertForbidden();
        config(['app.url' => 'https://stage.clubunio.com']);
        $this->get('/clubunio-erpnext-site/club-a/open')->assertNotFound();
        $this->check(self::SITE_A, '1', 'office-a')->assertNotFound();
    }

    private function check(string $site, string $secretDigit, string $subject, string $issuer = self::ISSUER)
    {
        return $this->postJson('/api/clubunio/erpnext-site/'.$site.'/authorize', compact('issuer', 'subject'), [
            'Authorization' => 'Bearer '.str_repeat($secretDigit, 64),
        ]);
    }
}
