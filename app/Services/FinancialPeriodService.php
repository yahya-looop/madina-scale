<?php

namespace App\Services;

use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialPeriodService
{
    public function assertDateIsOpen(string $date): void
    {
        $period = FinancialPeriod::query()
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->lockForUpdate()->first();

        if ($period?->status === 'closed') {
            throw ValidationException::withMessages(['entry_date' => "Financial period {$period->name} is closed. Reopen it through the controlled finance workflow before posting." ]);
        }
    }

    public function close(FinancialPeriod $period, User $actor, ?string $note): FinancialPeriod
    {
        return DB::transaction(function () use ($period, $actor, $note): FinancialPeriod {
            $locked = FinancialPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($locked->status !== 'open') {
                throw ValidationException::withMessages(['period' => 'Only an open financial period can be closed.']);
            }
            $overlap = FinancialPeriod::query()->where('id', '!=', $locked->id)
                ->whereDate('starts_on', '<=', $locked->ends_on)->whereDate('ends_on', '>=', $locked->starts_on)->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['period' => 'This period overlaps another configured financial period.']);
            }
            $unbalanced = DB::table('journal_entry_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->where('j.status', 'posted')->whereBetween('j.entry_date', [$locked->starts_on, $locked->ends_on])
                ->selectRaw('COALESCE(SUM(l.debit),0) as debit, COALESCE(SUM(l.credit),0) as credit')->first();
            if (bccomp((string) $unbalanced->debit, (string) $unbalanced->credit, 2) !== 0) {
                throw ValidationException::withMessages(['period' => 'Period cannot close because the posted general ledger is out of balance.']);
            }
            $locked->update(['status' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'closing_note' => $note]);
            return $locked->fresh(['closer']);
        }, 3);
    }

    public function reopen(FinancialPeriod $period, User $actor, string $reason): FinancialPeriod
    {
        return DB::transaction(function () use ($period, $actor, $reason): FinancialPeriod {
            $locked = FinancialPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($locked->status !== 'closed') {
                throw ValidationException::withMessages(['period' => 'Only a closed financial period can be reopened.']);
            }
            $locked->update(['status' => 'open', 'reopened_by' => $actor->id, 'reopened_at' => now(), 'closing_note' => trim((string) $locked->closing_note)."\nReopened: ".trim($reason)]);
            return $locked->fresh(['closer', 'reopener']);
        }, 3);
    }
}
