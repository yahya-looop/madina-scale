<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sslcommerz_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('settlement_reference', 100)->unique();
            $table->date('settlement_date');
            $table->string('currency', 3)->default('BDT');
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('fee_amount', 14, 2);
            $table->decimal('refund_amount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('actual_bank_amount', 14, 2);
            $table->foreignId('bank_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('fee_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('bank_reference', 120)->nullable();
            $table->string('source_file_name', 255)->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reconciled_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['location_id', 'status', 'settlement_date']);
        });

        Schema::create('sslcommerz_settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('settlement_id')->constrained('sslcommerz_settlements')->restrictOnDelete();
            $table->string('line_type', 16);
            $table->string('reference', 120)->unique();
            $table->string('original_reference', 120)->nullable();
            $table->foreignId('payment_attempt_id')->nullable()->unique()->constrained('storefront_payment_attempts')->restrictOnDelete();
            $table->foreignId('payment_refund_id')->nullable()->unique()->constrained('storefront_payment_refunds')->restrictOnDelete();
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->decimal('refund_amount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->timestampsTz();
            $table->index(['settlement_id', 'line_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sslcommerz_settlement_lines');
        Schema::dropIfExists('sslcommerz_settlements');
    }
};
