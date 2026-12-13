<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        Schema::connection('clubunio')->create('clubora.erpnext_member_links', function (Blueprint $table): void {
            $table->uuid('site_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('member_id');
            $table->string('kind', 12);
            $table->string('remote_id', 140)->nullable();
            $table->timestampTz('attempted_at');
            $table->timestampTz('confirmed_at')->nullable();
            $table->boolean('failed')->default(false);
            $table->primary(['site_id', 'member_id', 'kind']);
            $table->unique(['site_id', 'kind', 'remote_id'], 'erp_member_site_remote_unique');
            $table->foreign(['tenant_id', 'site_id'])->references(['tenant_id', 'id'])->on('clubora.erpnext_sites');
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('clubora.members');
        });
    }
};
