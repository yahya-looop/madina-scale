<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingEventOutbox extends Model
{
    protected $table = 'marketing_event_outbox';

    protected $fillable = [
        'provider', 'event_name', 'event_id', 'sales_order_id', 'customer_id',
        'attribution', 'consent_snapshot', 'value', 'currency', 'status',
        'attempts', 'next_attempt_at', 'delivered_at', 'provider_response', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'attribution' => 'array',
            'consent_snapshot' => 'array',
            'provider_response' => 'array',
            'value' => 'decimal:2',
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
