<?php

use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        $sqliteTest = app()->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:';
        if (! $sqliteTest && ! StageMigrationTarget::allows($db)
            && ! (PHP_SAPI === 'cli' && config('app.url') === 'https://dev.clubunio.ch' && $db->getDatabaseName() === 'clubunio_dev')) {
            throw new LogicException('Reviewed ClubUnio target required');
        }
        $schema = $db->getSchemaBuilder();
        $schema->create('clubunio.bexio_invoice_import_cursors', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->bigInteger('tenant_id');
            $t->string('connection_hash', 64);
            $t->unsignedBigInteger('offset')->default(0);
            $t->unsignedBigInteger('version')->default(0);
            $t->timestampsTz();
            $t->unique(['tenant_id', 'connection_hash'], 'bexio_invoice_cursor_identity');
        });
        $schema->create('clubunio.bexio_invoice_import_runs', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->bigInteger('tenant_id');
            $t->bigInteger('actor_id');
            $t->string('connection_hash', 64);
            $t->string('state', 32);
            $t->unsignedBigInteger('cursor')->default(0);
            $t->json('summary')->nullable();
            $t->string('error_code', 64)->nullable();
            $t->timestampsTz();
            $t->index(['tenant_id', 'connection_hash', 'id'], 'bexio_invoice_runs_tenant');
        });
        $schema->create('clubunio.bexio_invoice_imports', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->bigInteger('tenant_id');
            $t->string('connection_hash', 64);
            $t->string('remote_id', 15);
            $t->bigInteger('invoice_id')->nullable();
            $t->bigInteger('member_id')->nullable();
            $t->bigInteger('run_id');
            $t->boolean('provider_owned')->default(false);
            $t->string('state', 32);
            $t->string('attention_code', 64)->nullable();
            $t->string('contact_id', 15)->nullable();
            $t->string('contact_number')->nullable();
            $t->string('document_nr')->nullable();
            $t->string('remote_status', 32)->nullable();
            $t->string('currency', 3)->nullable();
            $t->string('source_hash', 64)->nullable();
            $t->bigInteger('total_cents')->nullable();
            $t->bigInteger('paid_cents')->nullable();
            $t->bigInteger('credit_cents')->nullable();
            $t->bigInteger('remaining_cents')->nullable();
            $t->bigInteger('overpaid_cents')->nullable();
            $t->date('issued_on')->nullable();
            $t->date('due_on')->nullable();
            $t->json('positions')->nullable();
            $t->timestampTz('observed_at')->nullable();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'connection_hash', 'remote_id'], 'bexio_invoice_import_identity');
            $t->index(['tenant_id', 'invoice_id'], 'bexio_invoice_import_local');
            $t->index(['tenant_id', 'state'], 'bexio_invoice_import_attention');
        });
        if (! $sqliteTest) {
            $db->unprepared(<<<'SQL'
ALTER TABLE clubunio.bexio_invoice_import_cursors ADD FOREIGN KEY (tenant_id) REFERENCES clubunio.tenants(id);
ALTER TABLE clubunio.bexio_invoice_import_runs ADD FOREIGN KEY (tenant_id) REFERENCES clubunio.tenants(id), ADD FOREIGN KEY (actor_id) REFERENCES clubunio.accounts(id), ADD UNIQUE (tenant_id,id);
ALTER TABLE clubunio.bexio_invoice_imports
 ADD FOREIGN KEY (tenant_id,invoice_id) REFERENCES clubunio.invoices(tenant_id,id),
 ADD FOREIGN KEY (tenant_id,member_id) REFERENCES clubunio.members(tenant_id,id),
 ADD FOREIGN KEY (tenant_id,run_id) REFERENCES clubunio.bexio_invoice_import_runs(tenant_id,id),
 ADD CHECK (NOT provider_owned OR invoice_id IS NOT NULL);
SQL);
        }
    }

    public function down(): void
    {
        throw new LogicException('Retain provider ownership and import identities; reviewed restore required');
    }
};
