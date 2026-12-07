<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->foreignId('active_order_id')->nullable()->unique()->constrained('sales_orders')->nullOnDelete();
            $table->string('provider', 32)->default('sslcommerz');
            $table->string('transaction_id', 64)->unique();
            $table->string('session_key', 100)->nullable()->index();
            $table->text('gateway_page_url')->nullable();
            $table->string('gateway_reference', 100)->nullable()->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('store_amount', 14, 2)->nullable();
            $table->decimal('gateway_fee_amount', 14, 2)->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->string('status', 24)->default('initiating')->index();
            $table->string('gateway_status', 40)->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->index(['sales_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_payment_attempts');
    }
};
