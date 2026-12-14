<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationLine extends Model
{
    protected $fillable = ['bank_reconciliation_id', 'transaction_date', 'description', 'reference', 'amount', 'journal_entry_line_id', 'status'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function reconciliation(): BelongsTo { return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id'); }
    public function journalLine(): BelongsTo { return $this->belongsTo(JournalEntryLine::class, 'journal_entry_line_id'); }
}
