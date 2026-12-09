<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SslCommerzSettlement extends Model
{
    protected $fillable = [
        'settlement_reference', 'settlement_date', 'currency', 'gross_amount',
        'fee_amount', 'refund_amount', 'net_amount', 'actual_bank_amount',
        'bank_account_id', 'fee_account_id', 'location_id', 'bank_reference',
        'source_file_name', 'status', 'journal_entry_id', 'notes',
        'imported_by', 'reconciled_by', 'reconciled_at', 'voided_by', 'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'settlement_date' => 'date',
            'gross_amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'actual_bank_amount' => 'decimal:2',
            'reconciled_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SslCommerzSettlementLine::class, 'settlement_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'bank_account_id');
    }

    public function feeAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'fee_account_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
