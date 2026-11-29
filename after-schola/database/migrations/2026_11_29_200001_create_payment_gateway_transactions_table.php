<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('provider', 30)->default('midtrans');
            $table->string('mode', 20)->default('mock');
            $table->string('order_id', 80)->unique();
            $table->string('snap_token', 255)->nullable();
            $table->string('redirect_url', 500)->nullable();
            $table->string('payment_type', 40)->nullable();
            $table->string('channel_code', 40)->nullable();
            $table->string('payment_code', 160)->nullable();
            $table->decimal('gross_amount', 14, 2);
            $table->string('transaction_status', 30)->default('pending');
            $table->string('fraud_status', 30)->nullable();
            $table->string('status_code', 10)->nullable();
            $table->string('external_transaction_id', 120)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['invoice_id', 'transaction_status'], 'pgt_invoice_status_idx');
            $table->index(['provider', 'transaction_status'], 'pgt_provider_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_transactions');
    }
};
