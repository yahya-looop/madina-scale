<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialYearClosing extends Model
{
    protected $fillable = ['financial_period_id', 'location_id', 'journal_entry_id', 'total_income', 'total_expenses', 'net_result', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['total_income' => 'decimal:2', 'total_expenses' => 'decimal:2', 'net_result' => 'decimal:2', 'closed_at' => 'datetime'];
    }

    public function period(): BelongsTo { return $this->belongsTo(FinancialPeriod::class, 'financial_period_id'); }
    public function journal(): BelongsTo { return $this->belongsTo(JournalEntry::class, 'journal_entry_id'); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
}
