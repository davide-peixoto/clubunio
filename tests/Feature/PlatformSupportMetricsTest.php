<?php

namespace Tests\Feature;

use App\ClubUnio\Services\{PlatformSupportMetrics, SupportBusinessHours};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

final class PlatformSupportMetricsTest extends TestCase
{
    private const ORIGIN = 'https://owner.example.test';
    private array $issues = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 11:00:00 Europe/Zurich'));
        Http::preventStrayRequests();
        config([
            'app.timezone' => 'UTC',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-owner-erpnext' => [
                'enabled' => true, 'namespace' => 'test', 'origin' => self::ORIGIN, 'timezone' => 'Europe/Zurich',
                'api_key' => 'test_api_key', 'api_secret' => 'test_api_secret',
            ],
        ]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text);
CREATE TABLE clubora.support_tickets (id text PRIMARY KEY, tenant_id integer, subject text, status text, audience text, assignee_id integer, created_at text);
CREATE TABLE clubora.platform_erpnext_customers (tenant_id integer PRIMARY KEY, customer_id text, status text, origin text, reference text);
CREATE TABLE clubora.support_erpnext_links (ticket_id text PRIMARY KEY, tenant_id integer, customer_id text, issue_id text, origin text, reference text);
CREATE TABLE clubora.support_erpnext_replies (ticket_id text, origin text, created_at text, imported_at text, body text);
INSERT INTO clubora.tenants VALUES(1,'Club A'), (2,'Club B');
INSERT INTO clubora.platform_erpnext_customers VALUES
    (1,'C-1','linked','https://owner.example.test','clubunio:owner:test:tenant:1'),
    (2,'C-2','linked','https://owner.example.test','clubunio:owner:test:tenant:2');
INSERT INTO clubora.support_tickets VALUES('source', 1, 'Private club ticket', 'open', 'club', NULL, '2026-10-30 13:00:00');
SQL);
    }

    private function ticket(int $id, int $club = 1, string $created = '2027-01-04 07:00:00+00:00'): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.support_tickets')->insert([
            'id' => "T-$id", 'tenant_id' => $club, 'audience' => 'platform', 'subject' => "Escalated $id",
            'status' => 'open', 'created_at' => $created,
        ]);
        $ref = "clubunio:owner:test:ticket:T-$id";
        $db->table('clubora.support_erpnext_links')->insert([
            'ticket_id' => "T-$id", 'tenant_id' => $club, 'origin' => self::ORIGIN, 'reference' => $ref,
            'issue_id' => "I-$id", 'customer_id' => "C-$club",
        ]);
        $this->issues[$id] = [
            'name' => "I-$id", 'customer' => "C-$club", 'custom_clubunio_owner_reference' => $ref,
            'custom_clubunio_tenant_reference' => "clubunio:owner:test:tenant:$club",
            'priority' => 'CU-P1', 'issue_type' => 'CU-S02-LOGIN', 'status' => 'Open', '_assign' => null,
            'creation' => CarbonImmutable::parse($created)->setTimezone('Europe/Zurich')->addMinute()->toDateTimeString(),
        ];
    }

    private function reply(int $id, string $time, string $body = 'Reviewed answer', string $origin = self::ORIGIN): void
    {
        DB::connection('clubunio')->table('clubora.support_erpnext_replies')->insert([
            'ticket_id' => "T-$id", 'origin' => $origin, 'body' => $body, 'created_at' => '2027-01-04 07:01:00+00:00',
            'imported_at' => "2027-01-04 $time+00:00",
        ]);
    }

    public function test_deadlines_respect_pauses_holidays_weekends_and_both_clock_changes(): void
    {
        $calendar = config('clubunio-support-metrics');
        $calendar['holidays'][] = '2027-01-05';
        $hours = new SupportBusinessHours($calendar);
        foreach ([
            ['2026-12-24 16:30', 2, '2026-12-28 09:30'],
            ['2027-01-04 11:00', 4, '2027-01-04 16:00'],
            ['2027-01-04 12:15', 8, '2027-01-06 12:00'],
            ['2027-01-04 17:00', 24, '2027-01-08 17:00'],
            ['2026-03-27 16:00', 2, '2026-03-30 09:00'],
            ['2026-10-23 16:00', 2, '2026-10-26 09:00'],
        ] as [$start, $target, $expected]) {
            $from = CarbonImmutable::parse($start, 'Europe/Zurich')->utc();
            $to = $hours->deadline($from, $target);
            $this->assertSame($expected, $to->format('Y-m-d H:i'));
            $this->assertSame(60 * $target, $hours->minutes($from, $to));
        }
        $this->assertNull($hours->minutes($to, $from));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['Hold'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['On Hold'])]
    public function test_one_scoped_read_measures_first_import_and_separates_hold_replied_and_closed(string $hold): void
    {
        $this->ticket(1, 1, '2026-12-31 15:00:00+00:00');
        $this->ticket(2);
        $this->ticket(3, 2);
        $this->ticket(4);
        $this->issues[1]['issue_type'] = 'CU-S11-FEATURE';
        $this->issues[2]['status'] = 'Replied';
        $this->issues[2]['_assign'] = '["agent@example.invalid"]';
        $this->issues[3]['status'] = 'Resolved';
        $this->issues[3]['sla_resolution_date'] = '2027-01-04 10:30:00.000000';
        $this->issues[4]['status'] = $hold;
        $this->issues[4]['priority'] = 'CU-P3';
        $this->issues[4]['sla_resolution_date'] = '2027-01-04 08:30:00'; // Stale on reopened case.
        DB::connection('clubunio')->table('clubora.support_tickets')->where('id', 'T-4')->update(['assignee_id' => 10]);
        $this->reply(1, '07:01:00', ' [ack] Received');
        $this->reply(2, '07:05:00', '[ACK] Received');
        $this->reply(2, '07:06:00', 'Foreign issue', 'https://another.example.test');
        $this->reply(2, '09:45:00');
        $this->reply(2, '09:00:00');
        $this->reply(3, '09:00:01');
        Http::fake([self::ORIGIN.'/*' => Http::response(['data' => array_values($this->issues)])]);

        $data = app(PlatformSupportMetrics::class)->dashboard();
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $filter = json_decode($query['filters'], true)[0];
            $this->assertSame(['name', 'in'], array_slice($filter, 0, 2));
            $this->assertEqualsCanonicalizing(['I-1', 'I-2', 'I-3', 'I-4'], $filter[2]);
            $this->assertEmpty(array_intersect(['description', 'subject', 'body'], json_decode($query['fields'], true)));
            return $request->method() === 'GET' && str_starts_with($request->url(), self::ORIGIN.'/api/resource/Issue?');
        });
        $this->assertFalse($data['partial']);
        $this->assertFalse($data['truncated']);
        $this->assertSame('T-1', $data['rows'][0]['id']);
        $rows = collect($data['rows'])->keyBy('id');
        $this->assertSame('2027-01-04 09:00', $rows['T-1']['due_at']->format('Y-m-d H:i'));
        $this->assertSame('overdue', $rows['T-1']['sla']);
        $this->assertSame('met', $rows['T-2']['sla']);
        $this->assertSame('missed', $rows['T-3']['sla']);
        $this->assertSame('pending', $rows['T-4']['sla']);
        $this->assertNull($rows['T-4']['resolution_minutes']);
        $this->assertSame(120, $data['avg_response_minutes']);
        $this->assertSame(150, $data['avg_resolution_minutes']);
        $this->assertSame(1, $data['avg_transfer_minutes']);
        $this->assertSame(['CU-S02-LOGIN' => 3, 'CU-S11-FEATURE' => 1], $data['types']);
        $this->assertSame(['club' => 'Club A', 'total' => 3, 'active' => 3, 'effort_minutes' => null], $data['clubs'][0]);
        $this->assertSame([
            'total' => 4, 'active' => 3, 'open' => 1, 'critical' => 2, 'overdue' => 1,
            'unassigned' => 1, 'awaiting_club' => 1, 'on_hold' => 1, 'closed' => 1,
            'feature_requests' => 1, 'unknown_priority' => 0, 'unknown_assignment' => 0,
            'unknown_status' => 0, 'met' => 1, 'missed' => 1,
        ], $data['counts']);
        foreach (['Private club ticket', 'agent@example.invalid', 'Reviewed answer'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($data));
        }
    }

    public function test_cross_tenant_remote_and_unlinked_identifiers_do_not_produce_sla_facts(): void
    {
        foreach (range(1, 5) as $id) {
            $this->ticket($id);
        }
        $this->issues[1]['custom_clubunio_tenant_reference'] = 'clubunio:owner:test:tenant:2';
        $this->issues[2]['customer'] = 'C-2';
        $this->issues[3]['custom_clubunio_owner_reference'] = 'clubunio:owner:stage:ticket:T-3';
        $this->issues[4]['priority'] = 'High';
        $this->issues[4]['_assign'] = 'invalid';
        $this->issues[4]['issue_type'] = 'Untrusted label';
        DB::connection('clubunio')->table('clubora.support_erpnext_links')->where('ticket_id', 'T-5')->update(['origin' => 'https://foreign.example.test']);
        Http::fake([self::ORIGIN.'/*' => Http::response(['data' => array_values($this->issues)])]);
        $data = app(PlatformSupportMetrics::class)->dashboard();
        $this->assertTrue($data['partial']);
        $this->assertSame(4, $data['counts']['unknown_status']);
        $this->assertSame(5, $data['counts']['unknown_assignment']);
        $this->assertSame(5, $data['counts']['unknown_priority']);
        $this->assertSame(0, $data['counts']['critical']);
        $this->assertSame(0, $data['counts']['overdue']);
        $this->assertSame([], $data['types']);
        Http::assertSent(fn ($request) => !str_contains($request->url(), 'I-5'));
    }

    public function test_outage_retains_local_knowledge_and_never_invents_a_target(): void
    {
        $this->ticket(1);
        $this->reply(1, '07:00:01');
        Http::fake([self::ORIGIN.'/*' => Http::response([], 503)]);
        $data = app(PlatformSupportMetrics::class)->dashboard();
        $this->assertTrue($data['partial']);
        $this->assertSame(0, $data['avg_response_minutes']);
        $this->assertNull($data['avg_transfer_minutes']);
        $this->assertNull($data['avg_resolution_minutes']);
        $this->assertSame('unknown', $data['rows'][0]['sla']);
        $this->assertNull($data['rows'][0]['due_at']);
        $this->assertNull($data['rows'][0]['assigned']);
        Http::assertSentCount(1);
    }

    public function test_no_erp_tables_still_supports_a_bounded_aggregate_and_empty_queues(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('DROP TABLE clubora.support_erpnext_links');
        config(['clubunio-support-metrics' => null]);
        $dashboard = app(PlatformSupportMetrics::class);
        $this->assertSame(0, $dashboard->dashboard()['counts']['total']);
        foreach (range(1, 101) as $id) {
            $db->table('clubora.support_tickets')->insert([
                'id' => "T-$id", 'tenant_id' => 1, 'audience' => 'platform', 'subject' => "Escalated $id",
                'status' => $id === 1 ? 'closed' : 'open', 'created_at' => '2027-01-04 07:00:00+00:00',
            ]);
        }
        $data = $dashboard->dashboard();
        $this->assertTrue($data['truncated']);
        $this->assertSame(100, $data['counts']['active']);
        $this->assertCount(100, $data['rows']);
        Http::assertNothingSent();
    }
}
