<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Services\LegacyInvoiceArchive;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyInvoiceArchiveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-03 00:30:00', 'Europe/Zurich'));
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->unprepared("ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.invoices(id integer primary key, tenant_id integer, legacy_id integer, season_id integer, bexio_invoice_id text, active boolean);
            CREATE TABLE clubora.seasons(id integer primary key, tenant_id integer, ends_on text);
            CREATE TABLE clubora.bexio_invoice_imports(invoice_id integer, tenant_id integer);
            INSERT INTO clubora.seasons VALUES(1,12,'2026-06-30'),(2,12,'2027-06-30'),(3,12,NULL),(4,99,'2020-06-30'),(5,12,'2026-12-03');");
        foreach ([
            [1,12,1,1,null,true], // Legacy history: amount/status do not determine the archive.
            [2,12,2,1,'BEXIO-PAID',true],
            [3,12,null,1,null,true], // Native invoice.
            [4,12,4,2,null,true], // Current season.
            [5,12,5,3,null,true], // Unknown season end.
            [6,12,6,null,null,true],
            [7,12,7,4,null,true], // Cross-tenant season must not classify a record.
            [8,12,8,1,null,false],
            [9,12,9,1,null,true], // Independent Bexio import provenance protects the source.
            [10,12,-10,1,null,true],
            [11,12,11,5,null,true], // Season ending today is not completed yet in Zurich.
            [12,99,12,4,null,true],
        ] as $values) {
            $db->table('clubora.invoices')->insert(array_combine(['id','tenant_id','legacy_id','season_id','bexio_invoice_id','active'], $values));
        }
        $db->table('clubora.bexio_invoice_imports')->insert(['invoice_id' => 9, 'tenant_id' => 12]);
        // Unrelated metadata cannot protect another tenant's invoice.
        $db->table('clubora.bexio_invoice_imports')->insert(['invoice_id' => 1, 'tenant_id' => 99]);
    }

    public function test_only_migrated_completed_season_records_without_bexio_are_archived(): void
    {
        $this->assertSame([1,8,12], app(LegacyInvoiceArchive::class)->archivedIds()->orderBy('id')->pluck('id')->all());
        $this->assertSame([2,3,4,5,6,7,9,10,11], app(LegacyInvoiceArchive::class)
            ->apply(Invoice::where('tenant_id',12)->where('active',true))->orderBy('id')->pluck('id')->all());
    }

    public function test_show_archived_retains_access_constraints_and_never_mutates_records(): void
    {
        $before = DB::connection('clubunio')->table('clubora.invoices')->get()->toJson();
        $query = Invoice::where('tenant_id',12)->where('active',true)->whereIn('id',[1,2,12]);
        $this->assertSame([1,2], app(LegacyInvoiceArchive::class)->apply($query,true)->orderBy('id')->pluck('id')->all());
        $this->assertTrue(Invoice::where('tenant_id',12)->findOrFail(1)->active);
        $this->assertSame($before, DB::connection('clubunio')->table('clubora.invoices')->get()->toJson());
    }

    public function test_filament_default_and_explicit_false_hide_records_and_toggle_restores_them(): void
    {
        $filter = app(LegacyInvoiceArchive::class)->filter();
        foreach ([[], ['include'=>false], ['include'=>true]] as $data) {
            $query = Invoice::where('tenant_id',12)->where('active',true)->whereIn('id',[1,2]);
            $this->assertSame(($data['include']??false)?[1,2]:[2], $filter->apply($query,$data)->orderBy('id')->pluck('id')->all());
        }
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('invoice_archive.show', app(LegacyInvoiceArchive::class)->filter()->getLabel());
            $this->assertNotSame('invoice_archive.description', __('invoice_archive.description'));
        }
    }
}
