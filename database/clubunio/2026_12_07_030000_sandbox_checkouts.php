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
        $sqlite = DB::connection('clubunio')->getDriverName() === 'sqlite';
        $prefix = $sqlite ? '' : 'clubora.';
        if ($sqlite) {
            DB::connection('clubunio')->statement('CREATE UNIQUE INDEX clubora.sandbox_transaction_scope_unique ON integration_payment_transactions(id, tenant_id, connection_id, account_id)');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_payment_transactions', function (Blueprint $t) {
                $t->unique(['id', 'tenant_id', 'connection_id', 'account_id'], 'sandbox_transaction_scope_unique');
            });
        }
        Schema::connection('clubunio')->create('clubora.integration_sandbox_checkouts', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('connection_id');
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('payment_transaction_id');
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedInteger('invoice_revision')->nullable();
            $t->string('purpose', 64);
            $t->string('client_request_id', 36);
            $t->string('reference', 43);
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3)->default('CHF');
            $t->text('binding_encrypted');
            $t->string('active_key', 64)->nullable()->unique();
            $t->string('state', 24)->default('reserved');
            $t->text('checkout_url_encrypted')->nullable();
            $t->text('callback_token_encrypted');
            $t->string('callback_token_hash', 64);
            $t->timestamp('callback_expires_at');
            $t->string('creation_request_id', 50);
            $t->string('creation_lease_token', 64)->nullable();
            $t->timestamp('creation_lease_expires_at')->nullable();
            $t->string('capture_request_id', 50)->nullable();
            $t->unsignedInteger('capture_retry_indicator')->default(0);
            $t->string('capture_state', 24)->nullable();
            $t->string('last_error_code', 80)->nullable();
            $t->timestamp('last_signal_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'client_request_id'], 'sandbox_client_request_unique');
            $t->unique('payment_transaction_id', 'sandbox_transaction_unique');
            $t->unique(['account_id', 'reference'], 'sandbox_reference_unique');
            $t->index(['state', 'updated_at'], 'sandbox_recovery_index');
            $t->foreign(['payment_transaction_id', 'tenant_id', 'connection_id', 'account_id'], 'sandbox_transaction_scope_fk')
                ->references(['id', 'tenant_id', 'connection_id', 'account_id'])->on($prefix.'integration_payment_transactions');
            $t->foreign('invoice_id')->references('id')->on($prefix.'invoices');
        });
    }

    public function down(): void
    {
        if (DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->exists()) {
            throw new RuntimeException('sandbox_checkout_history_not_empty');
        }
        Schema::connection('clubunio')->drop('clubora.integration_sandbox_checkouts');
        if (DB::connection('clubunio')->getDriverName() === 'sqlite') {
            DB::connection('clubunio')->statement('DROP INDEX IF EXISTS clubora.sandbox_transaction_scope_unique');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_payment_transactions', fn (Blueprint $t) => $t->dropUnique('sandbox_transaction_scope_unique'));
        }
    }
};
