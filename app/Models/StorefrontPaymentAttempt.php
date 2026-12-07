<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorefrontPaymentAttempt extends Model
{
    protected $fillable = [
        'sales_order_id', 'financial_transaction_id', 'active_order_id', 'provider', 'transaction_id', 'session_key',
        'gateway_reference', 'gateway_page_url', 'amount', 'currency', 'status',
        'gateway_status', 'gateway_response', 'store_amount', 'gateway_fee_amount', 'verified_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'store_amount' => 'decimal:2',
            'gateway_fee_amount' => 'decimal:2',
            'gateway_response' => 'array',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(StorefrontPaymentRefund::class, 'payment_attempt_id');
    }
}
