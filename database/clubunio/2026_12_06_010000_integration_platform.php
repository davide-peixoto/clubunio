<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    protected $connection = 'clubunio';
    public function up(): void
    {
        $prefix = DB::connection('clubunio')->getDriverName() === 'sqlite' ? '' : 'clubora.';
        Schema::connection('clubunio')->create('clubora.integration_connections', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('provider', 32);
            $table->string('mode', 24)->default('simulation');
            $table->string('status', 24)->default('disabled');
            $table->unsignedInteger('revision')->default(1);
            $table->json('settings')->nullable();
            $table->text('credentials')->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'mode']);
            $table->foreign('tenant_id')->references('id')->on($prefix.'tenants');
            $table->foreign('updated_by')->references('id')->on($prefix.'accounts');
        });
    }
};
