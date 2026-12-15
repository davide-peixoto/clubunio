<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $schema = Schema::connection('clubunio');
        $schema->table('clubora.erpnext_invoice_transfers', function (Blueprint $table): void {
            $table->jsonb('fiscal_snapshot')->nullable();
        });
        $schema->table('clubora.invoice_lines', function (Blueprint $table): void {
            $table->string('erpnext_article_code', 140)->nullable();
        });
    }
};
