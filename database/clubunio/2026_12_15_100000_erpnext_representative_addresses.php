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
        $schema->create('clubora.erpnext_representative_addresses', function (Blueprint $table): void {
            $table->foreignId('tenant_id');
            $table->foreignId('member_id');
            $table->foreignId('representative_id');
            $table->string('identity_hash', 64);
            $table->string('street', 120);
            $table->string('house_number', 20)->nullable();
            $table->string('postal_code', 4);
            $table->string('city', 120);
            $table->timestampsTz();
            $table->primary(['tenant_id', 'member_id', 'representative_id'], 'erpnext_rep_address_pk');
            $table->foreign(['tenant_id', 'member_id', 'representative_id'], 'erpnext_rep_address_recipient_fk')
                ->references(['tenant_id', 'member_id', 'id'])->on('clubora.member_representatives');
        });
        $schema->table('clubora.erpnext_invoice_transfers', function (Blueprint $table): void {
            $table->string('recipient_hash', 64)->nullable();
        });
    }
};
