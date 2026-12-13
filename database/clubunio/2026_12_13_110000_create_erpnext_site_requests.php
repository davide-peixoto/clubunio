<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        Schema::connection('clubunio')->create('clubora.erpnext_site_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->unique()->references('id')->on('clubora.tenants');
            $table->foreignId('admin_id')->references('id')->on('clubora.accounts');
            $table->json('payload');
            $table->string('state', 24);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('available_at');
            $table->timestampTz('lease_until')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->timestampsTz();
            $table->index(['state', 'available_at']);
        });
    }
};
