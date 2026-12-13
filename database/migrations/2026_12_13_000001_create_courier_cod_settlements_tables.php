<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('courier_cod_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('statement_reference', 160);
            $table->string('payout_reference', 160)->nullable();
            $table->date('payout_date')->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->decimal('gross_cod', 14, 2)->default(0);
            $table->decimal('delivery_charges', 14, 2)->default(0);
            $table->decimal('cod_fees', 14, 2)->default(0);
            $table->decimal('return_charges', 14, 2)->default(0);
            $table->decimal('adjustments', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->default(0);
            $table->decimal('received_amount', 14, 2)->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->string('status', 24)->default('imported');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'statement_reference']);
            $table->index(['provider', 'status', 'payout_date']);
        });

        Schema::create('courier_cod_settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('courier_cod_settlement_id')->constrained('courier_cod_settlements')->cascadeOnDelete();
            $table->foreignId('sales_order_shipment_id')->nullable()->constrained('sales_order_shipments')->nullOnDelete();
            $table->string('tracking_code', 160);
            $table->string('invoice_reference', 160)->nullable();
            $table->decimal('gross_cod', 14, 2)->default(0);
            $table->decimal('delivery_charge', 14, 2)->default(0);
            $table->decimal('cod_fee', 14, 2)->default(0);
            $table->decimal('return_charge', 14, 2)->default(0);
            $table->decimal('adjustment', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->default(0);
            $table->string('match_status', 20)->default('unmatched');
            $table->char('row_hash', 64);
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->unique(['courier_cod_settlement_id', 'row_hash'], 'courier_cod_settlement_lines_row_hash_unique');
            $table->index(['sales_order_shipment_id', 'match_status']);
            $table->index(['tracking_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_cod_settlement_lines');
        Schema::dropIfExists('courier_cod_settlements');
    }
};
