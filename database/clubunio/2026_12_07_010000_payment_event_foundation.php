<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $prefix = DB::connection('clubunio')->getDriverName() === 'sqlite' ? '' : 'clubora.';
        Schema::connection('clubunio')->create('clubora.integration_payment_accounts', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('connection_id');
            $t->string('provider', 32);
            $t->string('mode', 24);
            $t->string('external_account_id', 160);
            $t->string('status', 24)->default('ready');
            $t->timestamps();
            $t->unique(['provider', 'mode', 'external_account_id'], 'payment_account_external_unique');
            $t->unique(['id', 'tenant_id', 'connection_id'], 'payment_account_scope_unique');
            $t->foreign('connection_id')->references('id')->on($prefix.'integration_connections');
            $t->foreign('tenant_id')->references('id')->on($prefix.'tenants');
        });
        Schema::connection('clubunio')->create('clubora.integration_payment_transactions', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('connection_id');
            $t->string('provider', 32);
            $t->string('mode', 24);
            $t->string('reference', 100);
            $t->string('external_checkout_id', 160)->nullable();
            $t->string('external_payment_id', 160)->nullable();
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3);
            $t->unsignedBigInteger('invoice_attempt_id')->nullable();
            $t->string('origin', 32);
            $t->string('state', 24)->default('pending');
            $t->text('fixture_snapshot')->nullable();
            $t->unsignedInteger('snapshot_revision')->default(0);
            $t->unsignedInteger('processed_snapshot_revision')->default(0);
            $t->timestamps();
            $t->unique(['account_id', 'reference'], 'payment_transaction_reference_unique');
            $t->unique(['account_id', 'external_checkout_id'], 'payment_checkout_external_unique');
            $t->unique(['account_id', 'external_payment_id'], 'payment_payment_external_unique');
            $t->foreign(['account_id', 'tenant_id', 'connection_id'], 'payment_transaction_account_fk')->references(['id', 'tenant_id', 'connection_id'])->on($prefix.'integration_payment_accounts');
            $t->foreign('invoice_attempt_id')->references('id')->on($prefix.'integration_payment_attempts');
        });
        Schema::connection('clubunio')->create('clubora.integration_payment_events', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('connection_id');
            $t->string('provider', 32);
            $t->string('mode', 24);
            $t->string('event_key', 160);
            $t->string('event_type', 100);
            $t->string('object_kind', 24);
            $t->string('object_id', 160);
            $t->text('envelope');
            $t->string('envelope_hash', 64);
            $t->string('status', 24)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->unsignedInteger('delivery_count')->default(1);
            $t->boolean('recheck_requested')->default(false);
            $t->timestamp('available_at');
            $t->string('lease_token', 64)->nullable();
            $t->timestamp('lease_expires_at')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->string('last_error_code', 80)->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'event_key'], 'payment_event_receipt_unique');
            $t->index(['account_id', 'status', 'available_at'], 'payment_event_claim_index');
            $t->foreign(['account_id', 'tenant_id', 'connection_id'], 'payment_event_account_fk')->references(['id', 'tenant_id', 'connection_id'])->on($prefix.'integration_payment_accounts');
        });
    }

    public function down(): void
    {
        foreach (['integration_payment_events', 'integration_payment_transactions', 'integration_payment_accounts'] as $table) {
            Schema::connection('clubunio')->dropIfExists('clubora.'.$table);
        }
    }
};
