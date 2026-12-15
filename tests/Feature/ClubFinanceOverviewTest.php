<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ClubFinanceOverview;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ClubFinanceOverviewTest extends TestCase
{
    private const SITE = 'c6c3f6d4-4f94-4920-b064-4fa0a568d924';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://dev.clubunio.ch',
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'clubunio-erpnext.enabled' => true,
            'clubunio-erpnext-sites.enabled' => true,
            'clubunio-accounting-balances.enabled' => true,
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $this->travelTo(now('Europe/Zurich')->setDate(2026, 12, 15)->setTime(12, 0));
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->unprepared("
            ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.tenants (id INTEGER PRIMARY KEY, active BOOLEAN, accounting_provider TEXT);
            CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN);
            CREATE TABLE clubora.tenant_accounts (tenant_id INTEGER, account_id INTEGER, role TEXT);
            CREATE TABLE clubora.invoices (id INTEGER PRIMARY KEY, tenant_id INTEGER, active BOOLEAN, bexio_invoice_id INTEGER);
            CREATE TABLE clubora.erpnext_invoice_transfers (tenant_id INTEGER, invoice_id INTEGER, remote_id TEXT,
                state TEXT, total_cents INTEGER, balance_state TEXT, balance_due_on TEXT,
                balance_remaining_cents INTEGER, balance_observed_at TEXT);
            CREATE TABLE clubora.bexio_balances (tenant_id INTEGER, object_type TEXT, object_id INTEGER);
            CREATE TABLE clubora.erpnext_sites (id TEXT PRIMARY KEY, tenant_id INTEGER, origin TEXT, company TEXT, state TEXT);
            CREATE TABLE clubora.tenant_settings (id INTEGER PRIMARY KEY, tenant_id INTEGER, area TEXT, key TEXT, encrypted_value TEXT);
            INSERT INTO clubora.tenants VALUES (1, 1, 'erpnext');
            INSERT INTO clubora.accounts VALUES (1, 1, 0);
            INSERT INTO clubora.tenant_accounts VALUES (1, 1, 'office');
            INSERT INTO clubora.invoices VALUES (1, 1, 1, NULL);
            INSERT INTO clubora.erpnext_invoice_transfers VALUES
                (1, 1, 'SYNTHETIC-1', 'open', 5100, 'open', '2026-12-14', 5100, '2026-12-15 09:10:00');
        ");
        $origin = ErpNextSites::origin(self::SITE);
        $db->table('clubora.erpnext_sites')->insert([
            'id' => self::SITE, 'tenant_id' => 1, 'origin' => $origin, 'company' => 'Synthetic Club', 'state' => 'active',
        ]);
        $db->table('clubora.tenant_settings')->insert([
            'tenant_id' => 1, 'area' => 'erpnext', 'key' => 'ERPNEXT_CONNECTION',
            'encrypted_value' => Crypt::encryptString(json_encode([
                'origin' => $origin, 'company' => 'Synthetic Club', 'api_key' => 'fixture', 'api_secret' => 'token',
            ], JSON_THROW_ON_ERROR)),
        ]);
        $this->tenant = Tenant::findOrFail(1);
        Http::preventStrayRequests();
    }

    public function test_it_reads_chf_erpnext_ledger_from_the_bound_site(): void
    {
        $payload = [
            'site_uuid' => self::SITE, 'company' => 'Synthetic Club', 'currency' => 'CHF', 'as_of' => '2026-12-15',
            'cash_cents' => 0, 'result_cents' => -1500, 'budget' => ['amount_cents' => 50000, 'booked_cents' => 12575],
        ];
        Http::fake([$this->route().'*' => Http::response(['message' => $payload])]);

        $summary = $this->summary();

        $this->assertTrue($summary['ledger_enabled']);
        $this->assertSame($payload, $summary['ledger']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), $this->route().'?')
            && $request['company'] === 'Synthetic Club'
            && $request->hasHeader('Authorization', 'token fixture:token'));
    }

    public function test_it_keeps_receivables_visible_when_the_ledger_cannot_be_verified(): void
    {
        Http::fake([$this->route().'*' => Http::sequence()
            ->push([], 503)
            ->push(['message' => [
                'site_uuid' => 'f56f4905-e091-44f0-85c5-ff20d981bce9', 'company' => 'Synthetic Club',
                'currency' => 'CHF', 'as_of' => '2026-12-15', 'cash_cents' => 100,
                'result_cents' => 0, 'budget' => null,
            ]])]);

        foreach ([$this->summary(), $this->summary()] as $summary) {
            $this->assertTrue($summary['ledger_enabled']);
            $this->assertNull($summary['ledger']);
            $this->assertSame(0, $summary['unknown']);
            $this->assertSame(5100, $summary['open']);
            $this->assertSame(5100, $summary['overdue']);
        }
    }

    public function test_it_never_calls_a_ledger_for_an_inactive_site_or_different_provider(): void
    {
        DB::connection('clubunio')->table('clubora.erpnext_sites')->update(['state' => 'revoked']);
        $this->assertNull($this->summary()['ledger']);
        DB::connection('clubunio')->table('clubora.tenants')->update(['accounting_provider' => 'bexio']);
        $this->assertFalse($this->summary()['ledger_enabled']);
        Http::assertNothingSent();
    }

    private function summary(): array
    {
        return app(ClubFinanceOverview::class)->forClub(Account::findOrFail(1), $this->tenant);
    }

    private function route(): string
    {
        return ErpNextSites::origin(self::SITE).'/api/method/clubunio_accounting.dashboard.summary';
    }
}
