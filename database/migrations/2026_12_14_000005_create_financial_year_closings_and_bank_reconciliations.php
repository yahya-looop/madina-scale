<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        Schema::table('financial_periods', function (Blueprint $table): void {
            $table->string('period_type', 20)->default('regular')->after('name');
        });
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->string('cash_flow_activity', 16)->nullable()->after('is_cash_bank');
        });

        DB::table('financial_accounts')->updateOrInsert(
            ['code' => '3100'],
            ['name' => 'Retained Earnings', 'type' => 'equity', 'normal_balance' => 'credit', 'is_system' => true, 'is_cash_bank' => false, 'is_active' => true, 'description' => 'Accumulated net income or loss transferred through approved year-end closing.', 'created_at' => $now, 'updated_at' => $now],
        );
        DB::table('financial_accounts')->whereIn('code', ['1100', '1200', '2000', '2100', '4000', '4100', '5000', '6000', '6100'])->update(['cash_flow_activity' => 'operating']);
        DB::table('financial_accounts')->whereIn('code', ['3000'])->update(['cash_flow_activity' => 'financing']);

        Schema::create('financial_year_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_period_id')->constrained('financial_periods')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->decimal('total_income', 16, 2);
            $table->decimal('total_expenses', 16, 2);
            $table->decimal('net_result', 16, 2);
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at');
            $table->timestampsTz();
            $table->unique(['financial_period_id', 'location_id']);
        });

        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 60)->unique();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->date('statement_from');
            $table->date('statement_to');
            $table->decimal('opening_balance', 16, 2);
            $table->decimal('closing_balance', 16, 2);
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reconciled_at')->nullable();
            $table->timestampsTz();
            $table->index(['financial_account_id', 'statement_to', 'status']);
        });

        Schema::create('bank_reconciliation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->date('transaction_date');
            $table->string('description', 255);
            $table->string('reference', 120)->nullable();
            $table->decimal('amount', 16, 2);
            $table->foreignId('journal_entry_line_id')->nullable()->unique()->constrained('journal_entry_lines')->restrictOnDelete();
            $table->string('status', 16)->default('unmatched');
            $table->timestampsTz();
            $table->index(['bank_reconciliation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_lines');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('financial_year_closings');
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropColumn('cash_flow_activity');
        });
        Schema::table('financial_periods', function (Blueprint $table): void {
            $table->dropColumn('period_type');
        });
    }
};
