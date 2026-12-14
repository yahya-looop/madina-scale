<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    protected $fillable = ['reference', 'financial_account_id', 'location_id', 'statement_from', 'statement_to', 'opening_balance', 'closing_balance', 'status', 'created_by', 'reconciled_by', 'reconciled_at'];

    protected function casts(): array
    {
        return ['statement_from' => 'date', 'statement_to' => 'date', 'opening_balance' => 'decimal:2', 'closing_balance' => 'decimal:2', 'reconciled_at' => 'datetime'];
    }

    public function account(): BelongsTo { return $this->belongsTo(FinancialAccount::class, 'financial_account_id'); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function lines(): HasMany { return $this->hasMany(BankReconciliationLine::class); }
}
