<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ContributionBexioDispatchProjection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContributionBexioDispatchProjectionTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private object $dispatch;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->statement('CREATE TABLE clubora.invoices(id integer,tenant_id integer,member_id integer,season_id integer,active integer,bexio_invoice_id text)');
        $this->db->statement('CREATE TABLE clubora.invoice_lines(id integer,tenant_id integer,invoice_id integer,active integer,contribution integer,gross_amount text,discount text,net_amount text,bexio_product_id integer)');
        $this->db->table('clubora.invoices')->insert(['id' => 10, 'tenant_id' => 1, 'member_id' => 4, 'season_id' => 8, 'active' => 1, 'bexio_invoice_id' => '900']);
        $this->db->table('clubora.invoice_lines')->insert(['id' => 20, 'tenant_id' => 1, 'invoice_id' => 10, 'active' => 1, 'contribution' => 1,
            'gross_amount' => '400.00', 'discount' => '20.00', 'net_amount' => '380.00', 'bexio_product_id' => 70]);
        $this->tenant = (new Tenant)->forceFill(['id' => 1]);
        $this->dispatch = (object) ['id' => 30, 'tenant_id' => 1, 'kind' => 'invoice', 'invoice_id' => 10, 'remote_id' => '900',
            'connection_hash' => str_repeat('a', 64), 'expected_cents' => 25000,
            'payload' => json_encode(['contact_id' => 60, 'api_reference' => 'immutable-original', 'positions' => [['unit_price' => '250.00']]])];
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function schema(): void
    {
        $this->db->statement('CREATE TABLE clubora.contribution_bexio_adjustments(id integer,tenant_id integer,invoice_id integer,invoice_line_id integer,
            dispatch_id integer,remote_invoice_id text,remote_position_id text,connection_hash text,state text,calculation text,after_position text,remote_after text)');
    }

    private function accepted(array $changes = []): void
    {
        $this->db->table('clubora.contribution_bexio_adjustments')->insert($changes + ['id' => 1, 'tenant_id' => 1, 'invoice_id' => 10, 'invoice_line_id' => 20,
            'dispatch_id' => 30, 'remote_invoice_id' => '900', 'remote_position_id' => '33', 'connection_hash' => str_repeat('a', 64), 'state' => 'accepted',
            'calculation' => json_encode(['member_id' => 4, 'season_id' => 8, 'gross_cents' => 40000, 'discount_cents' => 2000, 'net_cents' => 38000, 'bexio_product_id' => 70]),
            'after_position' => json_encode(['type' => 'KbPositionArticle', 'unit_price' => '380.00', 'article_id' => 70]),
            'remote_after' => json_encode(['id' => 900, 'positions' => [['id' => 33, 'unit_price' => '380.00']]])]);
    }

    public function test_absent_schema_or_no_accepted_adjustment_preserves_original_contract(): void
    {
        self::assertSame($this->dispatch, app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch));
        $this->schema();
        self::assertSame($this->dispatch, app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch));
    }

    public function test_accepted_projection_keeps_creation_payload_immutable_and_does_not_write(): void
    {
        $this->schema();
        $this->accepted();
        $original = clone $this->dispatch;
        $this->db->enableQueryLog();
        $projection = app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch);
        self::assertNotSame($this->dispatch, $projection);
        self::assertEquals($original, $this->dispatch);
        self::assertSame(38000, $projection->expected_cents);
        $payload = json_decode($projection->payload, true);
        self::assertSame('380.00', $payload['positions'][0]['unit_price']);
        self::assertSame('immutable-original', $payload['api_reference']);
        self::assertSame(60, $payload['contact_id']);
        self::assertEmpty(array_filter($this->db->getQueryLog(), fn ($r) => preg_match('/^\s*(insert|update|delete)\b/i', $r['query'])));
    }

    public function test_pending_adjustment_blocks_old_finance_actions_instead_of_using_stale_total(): void
    {
        $this->schema();
        $this->accepted(['state' => 'uncertain']);
        $this->expectException(HttpException::class);
        app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch);
    }

    public function test_connection_or_local_amount_drift_blocks_the_projection(): void
    {
        $this->schema();
        $this->accepted();
        $this->db->table('clubora.invoice_lines')->where('id', 20)->update(['net_amount' => '379.00']);
        $this->expectException(HttpException::class);
        app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch);
    }

    public function test_foreign_connection_accepted_evidence_is_not_reused(): void
    {
        $this->schema();
        $this->accepted(['connection_hash' => str_repeat('b', 64)]);
        $this->expectException(HttpException::class);
        app(ContributionBexioDispatchProjection::class)->current($this->tenant, $this->dispatch);
    }
}
