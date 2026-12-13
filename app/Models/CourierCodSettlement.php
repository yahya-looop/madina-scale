<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourierCodSettlement extends Model
{
    protected $fillable = [
        'provider', 'statement_reference', 'payout_reference', 'payout_date', 'currency',
        'gross_cod', 'delivery_charges', 'cod_fees', 'return_charges', 'adjustments',
        'net_payable', 'received_amount', 'received_at', 'bank_account_id', 'journal_entry_id',
        'status', 'imported_by', 'reconciled_by', 'posted_by', 'posted_at', 'notes', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'payout_date' => 'date', 'received_at' => 'datetime', 'posted_at' => 'datetime',
            'metadata' => 'array', 'gross_cod' => 'decimal:2', 'delivery_charges' => 'decimal:2',
            'cod_fees' => 'decimal:2', 'return_charges' => 'decimal:2', 'adjustments' => 'decimal:2',
            'net_payable' => 'decimal:2', 'received_amount' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CourierCodSettlementLine::class, 'courier_cod_settlement_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'bank_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function journalEntries(): HasMany
    {
        return $this->hasMany(CourierCodSettlementJournal::class, 'courier_cod_settlement_id');
    }
}
