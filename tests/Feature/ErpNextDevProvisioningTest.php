<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\ErpNextSiteRequests;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ErpNextDevProvisioningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://dev.clubunio.ch',
            'app.key' => 'base64:'.base64_encode(str_repeat('p', 32)),
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-erpnext.enabled' => true,
            'clubunio-erpnext-sites.enabled' => true,
            'clubunio-erpnext-sites.provisioning_enabled' => true,
        ]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->unprepared("
            ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.tenants (id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT, accounting_provider TEXT DEFAULT 'none', created_at TEXT, updated_at TEXT);
            CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, username TEXT, active BOOLEAN, api_only BOOLEAN);
            CREATE TABLE clubora.tenant_accounts (account_id INTEGER, tenant_id INTEGER, role TEXT, portal_enabled BOOLEAN);
            CREATE TABLE clubora.platform_admins (account_id INTEGER, active BOOLEAN);
            CREATE TABLE clubora.platform_changes (actor_id INTEGER, tenant_id INTEGER, action TEXT, details TEXT);
            CREATE TABLE clubora.erpnext_sites (id TEXT PRIMARY KEY, tenant_id INTEGER UNIQUE, origin TEXT UNIQUE, company TEXT, template_version TEXT, state TEXT, authorization_hash TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE clubora.erpnext_site_requests (id TEXT PRIMARY KEY, tenant_id INTEGER UNIQUE, admin_id INTEGER, payload TEXT,
                state TEXT, attempts INTEGER DEFAULT 0, failure_code TEXT, created_at TEXT, updated_at TEXT, available_at TEXT, lease_until TEXT, lease_token TEXT);
            CREATE TABLE clubora.tenant_settings (id INTEGER PRIMARY KEY, tenant_id INTEGER, area TEXT, key TEXT, label TEXT, enabled BOOLEAN,
                value_type TEXT, is_secret BOOLEAN, encrypted_value TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE clubora.setting_changes (tenant_id INTEGER, setting_id INTEGER, actor_id INTEGER);
            CREATE TABLE clubora.erpnext_invoice_transfers (tenant_id INTEGER);
            CREATE TABLE clubora.erpnext_expense_transfers (tenant_id INTEGER);
            INSERT INTO clubora.accounts VALUES (1, 'operator@example.test', 1, 0), (2, 'club@example.test', 1, 0);
            INSERT INTO clubora.platform_admins VALUES (1, 1);
        ");
        Process::preventStrayProcesses();
        Http::preventStrayRequests();
    }

    public function test_club_creation_enqueues_and_retries_one_site_until_verified(): void
    {
        $club = $this->create();
        $db = DB::connection('clubunio');
        $requests = $db->table('clubora.erpnext_site_requests');
        $row = (clone $requests)->sole();
        $siteId = $row->id;
        $origin = ErpNextSites::origin($siteId);
        $this->assertSame($club->id, $row->tenant_id);
        $this->assertSame('queued', $row->state);
        $this->assertSame('none', $club->fresh()->accounting_provider);
        $instructions = json_decode($row->payload, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $instructions['requested_by']);
        $this->assertSame([
            'environment' => 'dev', 'site_uuid' => $siteId, 'template_version' => 'ch-club-v1',
            'legal_name' => 'Dev Club', 'tax_profile' => 'non_vat', 'company_abbr' => 'DC', 'language' => 'de',
            'fiscal_year_start' => '2026-07-01', 'fiscal_year_end' => '2027-06-30',
            'address' => ['street' => 'Musterstrasse', 'house_number' => '1', 'postal_code' => '4410', 'city' => 'Liestal'],
        ], $instructions['request']);

        $key = str_repeat('a', 24);
        $secret = str_repeat('b', 48);
        $ready = false;
        $processCalls = 0;
        $bearer = str_repeat('c', 64);
        Process::fake(function (PendingProcess $process) use ($instructions, $origin, $siteId, &$processCalls, $key, $secret, $bearer) {
            $this->assertSame(['/usr/local/libexec/clubunio-erpnext-dev-prepare'], $process->command);
            $this->assertSame(json_encode($instructions['request'], JSON_THROW_ON_ERROR), $process->input);
            if (++$processCalls === 1) {
                return Process::result(exitCode: 1, errorOutput: 'Client binding unavailable');
            }

            return Process::result(json_encode([
                'api_key' => $key, 'api_secret' => $secret, 'authorization_bearer' => $bearer,
                'manifest' => [
                    'environment' => 'dev', 'site_uuid' => $siteId, 'origin' => $origin, 'company' => 'Dev Club',
                    'template_version' => 'ch-club-v1', 'state' => 'awaiting_review', 'connection' => [
                        'company' => 'Dev Club', 'company_address' => 'Billing', 'territory' => 'Switzerland',
                        'customer_group' => 'Individual', 'item_code' => 'DUES', 'income_account' => 'Membership', 'due_days' => 30,
                    ],
                ],
            ], JSON_THROW_ON_ERROR));
        });
        Http::fake([$origin.'/api/method/clubunio_accounting.sso.health' => function (Request $request) use (&$ready, $origin, $siteId, $key, $secret) {
            $this->assertTrue($request->hasHeader('Authorization', 'token '.$key.':'.$secret));
            return $ready ? Http::response(['message' => ['environment' => 'dev', 'site_uuid' => $siteId,
                'site' => parse_url($origin, PHP_URL_HOST), 'company' => 'Dev Club', 'reference_field' => true, 'sso' => true]])
                : Http::response([], 503);
        }]);

        $this->artisan('clubunio:erpnext-provision-dev')->assertFailed();
        $this->assertSame('operator_unavailable', (clone $requests)->value('failure_code'));
        $this->assertFalse($db->table('clubora.erpnext_sites')->exists());
        Http::assertNothingSent();
        $this->artisan('clubunio:erpnext-provision-dev')->assertSuccessful();
        $this->assertSame(1, $processCalls);

        $this->travel(5)->minutes();
        $this->artisan('clubunio:erpnext-provision-dev', ['--tenant' => $club->id])->assertFailed();
        $this->assertSame('activation_unverified', (clone $requests)->value('failure_code'));
        $this->assertSame('awaiting_review', $db->table('clubora.erpnext_sites')->sole()->state);
        $this->assertSame('none', $club->fresh()->accounting_provider);

        $this->travel(10)->minutes();
        $ready = true;
        $this->artisan('clubunio:erpnext-provision-dev')->assertSuccessful();
        $this->artisan('clubunio:erpnext-provision-dev')->assertSuccessful();
        $this->assertSame(3, $processCalls);
        $this->assertSame('complete', (clone $requests)->sole()->state);
        $site = $db->table('clubora.erpnext_sites')->sole();
        $this->assertSame($siteId, $site->id);
        $this->assertSame('active', $site->state);
        $this->assertSame(hash('sha256', $bearer), $site->authorization_hash);
        $this->assertSame('erpnext', $club->fresh()->accounting_provider);
        $this->assertSame($secret, app(ErpNextConfiguration::class)->verifiedConnection($club)['api_secret']);
        $this->assertStringNotContainsString($secret, $db->table('clubora.tenant_settings')->value('encrypted_value'));
        $this->assertSame(3, (clone $requests)->value('attempts'));
    }

    public function test_unselected_or_invalid_requests_do_not_provision_and_stage_is_blocked(): void
    {
        $this->create(['erpnext' => ['enabled' => '0']]);
        $db = DB::connection('clubunio');
        try {
            $this->create(['slug' => 'bad-club'], ['fiscal_year_end' => '2028-06-30']);
            $this->fail('Expected validation failure');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('erpnext.fiscal_year_end', $exception->errors());
        }
        config(['app.url' => 'https://stage.clubunio.com']);
        try {
            $this->create(['slug' => 'stage-club']);
            $this->fail('Expected DEV-only rejection');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->artisan('clubunio:erpnext-provision-dev')->assertFailed();
        $this->assertFalse($db->table('clubora.erpnext_site_requests')->exists());
        $this->assertSame(1, $db->table('clubora.tenants')->count());
        Process::assertNothingRan();
    }

    public function test_stale_worker_cannot_complete_reclaimed_lease(): void
    {
        $club = $this->create();
        $queue = app(ErpNextSiteRequests::class);
        $first = $queue->claim($club->id);
        $this->assertNull($queue->claim($club->id));
        $this->travel(41)->minutes();
        $second = $queue->claim($club->id);
        $this->assertSame($first->id, $second->id);
        $this->assertNotSame($first->lease_token, $second->lease_token);
        $this->assertFalse($queue->finish($first, null));
        $this->assertTrue($queue->finish($second, null));
    }

    private function create(array $override = [], array $profile = []): Tenant
    {
        return app(PlatformAdministrationService::class)->create(Account::findOrFail(1), $override + [
            'name' => 'Dev Club', 'slug' => 'dev-club', 'username' => 'club@example.test', 'reason' => 'Synthetic DEV pilot',
            'erpnext' => $profile + [
                'enabled' => '1', 'company_abbr' => 'DC', 'language' => 'de',
                'fiscal_year_start' => '2026-07-01', 'fiscal_year_end' => '2027-06-30',
                'street' => 'Musterstrasse', 'house_number' => '1', 'postal_code' => '4410', 'city' => 'Liestal',
            ],
        ]);
    }
}
