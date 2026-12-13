<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorefrontPaymentRefund extends Model
{
    protected $fillable = [
        'payment_attempt_id', 'refund_reference', 'request_key', 'amount', 'remarks',
        'status', 'provider_reference', 'provider_response',
        'resolution_type', 'resolution_evidence', 'resolved_by', 'resolved_at',
        'requested_by', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'provider_response' => 'array',
            'processed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(StorefrontPaymentAttempt::class, 'payment_attempt_id');
    }
}
