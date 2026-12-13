<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_cod_settlements', function (Blueprint $table): void {
            $table->foreignId('bank_account_id')->nullable()->after('received_at')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->unique()->after('bank_account_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->after('reconciled_by')->constrained('users')->nullOnDelete();
            $table->timestampTz('posted_at')->nullable()->after('posted_by');
        });
    }

    public function down(): void
    {
        Schema::table('courier_cod_settlements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bank_account_id');
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('posted_by');
            $table->dropColumn('posted_at');
        });
    }
};
