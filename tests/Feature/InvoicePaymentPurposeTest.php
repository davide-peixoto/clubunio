<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\InvoicePaymentPurpose;
use App\ClubUnio\Mobile\MobileInvoicePaymentController;
use App\ClubUnio\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class InvoicePaymentPurposeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.invoices(id integer primary key,tenant_id integer,active boolean,invoice_category_id integer);
CREATE TABLE clubora.invoice_categories(id integer primary key,tenant_id integer,active boolean,code text,name text);
CREATE TABLE clubora.invoice_lines(id integer primary key,tenant_id integer,invoice_id integer,active boolean,contribution boolean,description text);
INSERT INTO clubora.invoices VALUES(7,1,1,1);
INSERT INTO clubora.invoice_categories VALUES(1,1,1,'other','Mitgliederbeitrag'),(2,1,1,'contribution','Andere Leistungen'),(3,2,1,'other','Foreign');
INSERT INTO clubora.invoice_lines VALUES(1,1,7,1,0,'Sponsorenlauf');
SQL);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function purpose(): ?string
    {
        // Deliberately forged/cached category data must not change the database decision.
        $invoice = new Invoice;
        $invoice->forceFill(['id' => 7, 'tenant_id' => 1, 'invoice_category_id' => 2]);

        return app(InvoicePaymentPurpose::class)->purpose($invoice);
    }

    public function test_stable_category_and_line_flags_identify_general_invoice_without_label_matching(): void
    {
        foreach (['fine', 'kit', 'merchandise', 'other'] as $code) {
            DB::connection('clubunio')->table('clubora.invoice_categories')->where('id', 1)->update(['code' => $code]);
            $this->assertSame('general_invoice', $this->purpose());
        }
        Http::assertNothingSent();
    }

    public function test_contribution_lines_and_older_contribution_categories_use_membership_rule(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.invoice_lines')->update(['contribution' => true]);
        $this->assertSame('membership_fee', $this->purpose());
        $db->table('clubora.invoices')->update(['invoice_category_id' => null]);
        $this->assertSame('membership_fee', $this->purpose());
        $db->table('clubora.invoices')->update(['invoice_category_id' => 2]);
        foreach ([false, null] as $flag) {
            $db->table('clubora.invoice_lines')->update(['contribution' => $flag]);
            $this->assertSame('membership_fee', $this->purpose());
        }
    }

    public function test_mixed_current_lines_cannot_bypass_a_disabled_membership_rule(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.invoice_lines')->insert(['id' => 2, 'tenant_id' => 1, 'invoice_id' => 7, 'active' => true, 'contribution' => true]);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoices')->update(['invoice_category_id' => 2]);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoice_lines')->where('id', 2)->update(['active' => false]);
        $this->assertSame('membership_fee', $this->purpose());
    }

    public function test_missing_unknown_and_foreign_category_fail_closed_for_general_lines(): void
    {
        $db = DB::connection('clubunio');
        foreach ([null, 3, 999] as $category) {
            $db->table('clubora.invoices')->update(['invoice_category_id' => $category]);
            $this->assertNull($this->purpose());
        }
        $db->table('clubora.invoices')->update(['invoice_category_id' => 1]);
        $db->table('clubora.invoice_categories')->where('id', 1)->update(['code' => 'sponsor_run']);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoice_categories')->where('id', 1)->update(['code' => 'other', 'active' => false]);
        $this->assertNull($this->purpose());
    }

    public function test_empty_unknown_line_flags_and_foreign_active_lines_are_not_general_invoices(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.invoice_lines')->update(['contribution' => null]);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoice_lines')->update(['contribution' => false, 'tenant_id' => 2]);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoice_lines')->update(['tenant_id' => 1, 'active' => false]);
        $this->assertNull($this->purpose());
    }

    public function test_fresh_invoice_and_line_evidence_wins_over_cached_attributes(): void
    {
        $db = DB::connection('clubunio');
        $this->assertSame('general_invoice', $this->purpose());
        $db->table('clubora.invoice_lines')->update(['contribution' => true]);
        $this->assertSame('membership_fee', $this->purpose());
        $db->table('clubora.invoices')->update(['active' => false]);
        $this->assertNull($this->purpose());
        $db->table('clubora.invoices')->update(['active' => true, 'tenant_id' => 2]);
        $this->assertNull($this->purpose());
    }

    public function test_missing_source_schema_is_not_assumed_to_be_general_invoice(): void
    {
        DB::connection('clubunio')->statement('DROP TABLE clubora.invoice_lines');
        $this->assertNull($this->purpose());
    }

    public function test_mobile_payload_cannot_supply_routing_or_source_decisions(): void
    {
        foreach (['purpose', 'capability', 'policy_id', 'policy_revision', 'source_type', 'source_id'] as $field) {
            $request = Request::create('/unused', 'POST', [$field => 'forged']);
            try {
                app(MobileInvoicePaymentController::class)($request);
                $this->fail('Untrusted routing input was accepted: '.$field);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        Http::assertNothingSent();
    }
}
