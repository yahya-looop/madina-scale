<?php

namespace App\Services;

use App\Models\FinancialPeriod;
use App\Models\FinancialYearClosing;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialYearEndService
{
    public function close(FinancialPeriod $period, Location $location, User $actor): FinancialYearClosing
    {
        return DB::transaction(function () use ($period, $location, $actor): FinancialYearClosing {
            $period = FinancialPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($period->status !== 'closed') {
                throw ValidationException::withMessages(['period' => 'A financial period must be closed before year-end closing.']);
            }
            if ($period->period_type !== 'fiscal_year') {
                throw ValidationException::withMessages(['period' => 'Year-end closing is available only for periods explicitly marked as a fiscal year.']);
            }
            if (FinancialYearClosing::query()->where('financial_period_id', $period->id)->where('location_id', $location->id)->exists()) {
                throw ValidationException::withMessages(['period' => 'This location already has a year-end closing for the selected period.']);
            }

            $accounts = DB::table('journal_entry_lines as l')
                ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->join('financial_accounts as a', 'a.id', '=', 'l.account_id')
                ->where('j.status', 'posted')->where('l.location_id', $location->id)
                ->whereBetween('j.entry_date', [$period->starts_on, $period->ends_on])
                ->whereIn('a.type', ['income', 'expense'])
                ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
                ->select('a.id', 'a.code', 'a.name', 'a.type')
                ->selectRaw('SUM(l.debit) as debit, SUM(l.credit) as credit')->orderBy('a.code')->get();

            $income = '0.00'; $expenses = '0.00'; $lines = [];
            foreach ($accounts as $account) {
                $debit = (string) $account->debit; $credit = (string) $account->credit;
                $balance = $account->type === 'income' ? bcsub($credit, $debit, 2) : bcsub($debit, $credit, 2);
                if (bccomp($balance, '0.00', 2) === 0) continue;
                if ($account->type === 'income') {
                    $income = bcadd($income, $balance, 2);
                    $lines[] = ['account_id' => $account->id, 'location_id' => $location->id, 'description' => 'Year-end close '.$period->name, 'debit' => max(0, (float) $balance), 'credit' => max(0, -(float) $balance)];
                } else {
                    $expenses = bcadd($expenses, $balance, 2);
                    $lines[] = ['account_id' => $account->id, 'location_id' => $location->id, 'description' => 'Year-end close '.$period->name, 'debit' => max(0, -(float) $balance), 'credit' => max(0, (float) $balance)];
                }
            }

            $net = bcsub($income, $expenses, 2);
            if (bccomp($net, '0.00', 2) === 0) {
                throw ValidationException::withMessages(['period' => 'There are no income or expense balances to close for this location and period.']);
            }
            $retained = FinancialAccount::query()->where('code', '3100')->where('is_active', true)->first();
            if (! $retained) throw ValidationException::withMessages(['account' => 'Retained Earnings account (3100) is missing or inactive.']);
            $lines[] = ['account_id' => $retained->id, 'location_id' => $location->id, 'description' => 'Transfer net result to retained earnings', 'debit' => max(0, -(float) $net), 'credit' => max(0, (float) $net)];

            $debitTotal = array_sum(array_column($lines, 'debit'));
            $creditTotal = array_sum(array_column($lines, 'credit'));
            if (abs($debitTotal - $creditTotal) >= 0.005) {
                throw ValidationException::withMessages(['period' => 'Calculated year-end closing journal is not balanced.']);
            }

            $journal = JournalEntry::query()->create([
                'entry_number' => 'YE-'.$period->id.'-'.$location->id,
                'entry_date' => $period->ends_on,
                'description' => 'Year-end closing — '.$period->name.' — '.$location->name,
                'status' => 'posted', 'source' => 'year_end_closing', 'reference' => 'PERIOD-'.$period->id,
                'location_id' => $location->id, 'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => now(),
            ]);
            $journal->lines()->createMany($lines);

            return FinancialYearClosing::query()->create([
                'financial_period_id' => $period->id, 'location_id' => $location->id, 'journal_entry_id' => $journal->id,
                'total_income' => $income, 'total_expenses' => $expenses, 'net_result' => $net,
                'closed_by' => $actor->id, 'closed_at' => now(),
            ]);
        }, 3);
    }
}
