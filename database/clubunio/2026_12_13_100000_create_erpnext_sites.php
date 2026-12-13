<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        Schema::connection('clubunio')->create('clubora.erpnext_sites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->unique()->references('id')->on('clubora.tenants');
            $table->string('origin', 255)->unique();
            $table->string('company', 140);
            $table->string('template_version', 40);
            $table->string('state', 24)->default('awaiting_review');
            $table->string('authorization_hash', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
        });
    }
};
