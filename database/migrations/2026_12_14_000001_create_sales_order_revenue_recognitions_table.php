<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('financial_accounts')->updateOrInsert(['code' => '1040'], [
            'name' => 'Courier COD Clearing',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_system' => true,
            'is_cash_bank' => false,
            'is_active' => true,
            'description' => 'COD amounts collected by couriers and awaiting bank payout.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('sales_order_revenue_recognitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_id')->unique()->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('sales_order_shipment_id')->constrained('sales_order_shipments')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->decimal('recognized_amount', 16, 2);
            $table->decimal('revenue_amount', 16, 2);
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->decimal('customer_advance_applied', 16, 2)->default(0);
            $table->decimal('courier_cod_receivable', 16, 2)->default(0);
            $table->decimal('accounts_receivable', 16, 2)->default(0);
            $table->timestampTz('recognized_at');
            $table->timestampsTz();
            $table->index(['recognized_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_revenue_recognitions');

        $accountId = DB::table('financial_accounts')->where('code', '1040')->value('id');
        if ($accountId && ! DB::table('journal_entry_lines')->where('account_id', $accountId)->exists()) {
            DB::table('financial_accounts')->where('id', $accountId)->delete();
        }
    }
};
