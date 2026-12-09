<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SslCommerzSettlementLine extends Model
{
    protected $fillable = [
        'settlement_id', 'line_type', 'reference', 'original_reference', 'payment_attempt_id',
        'payment_refund_id', 'gross_amount', 'fee_amount', 'refund_amount',
        'net_amount',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(SslCommerzSettlement::class, 'settlement_id');
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(StorefrontPaymentAttempt::class, 'payment_attempt_id');
    }

    public function paymentRefund(): BelongsTo
    {
        return $this->belongsTo(StorefrontPaymentRefund::class, 'payment_refund_id');
    }
}
