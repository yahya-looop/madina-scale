<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existing = DB::table('financial_accounts')->where('code', '1030')->first();
        if ($existing && $existing->name !== 'SSLCommerz Clearing') {
            throw new RuntimeException('Financial account code 1030 is already assigned. Resolve the chart-of-accounts code before enabling SSLCommerz.');
        }

        if (! $existing) {
            DB::table('financial_accounts')->insert([
                'code' => '1030',
                'name' => 'SSLCommerz Clearing',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_system' => true,
                'is_cash_bank' => true,
                'is_active' => true,
                'description' => 'Temporary clearing account for verified SSLCommerz gross collections pending bank settlement reconciliation.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $accountId = DB::table('financial_accounts')->where('code', '1030')->value('id');
        if (! $accountId) {
            return;
        }

        $hasJournalLines = DB::table('journal_entry_lines')->where('account_id', $accountId)->exists();
        if (! $hasJournalLines) {
            DB::table('financial_accounts')->where('id', $accountId)->delete();
        }
    }
};
