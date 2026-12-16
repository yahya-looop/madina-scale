<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbandonedCheckoutCapture extends Model
{
    protected $fillable = [
        'dedupe_key', 'session_hash', 'name', 'phone', 'normalized_phone',
        'email', 'normalized_email', 'division', 'district', 'area', 'address_line',
        'cart_snapshot', 'attribution', 'marketing_campaign_id', 'marketing_consent',
        'marketing_consent_at', 'consent_source', 'status', 'abandoned_at',
        'lead_id', 'customer_id', 'sales_order_id',
    ];

    protected function casts(): array
    {
        return [
            'cart_snapshot' => 'array',
            'attribution' => 'array',
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'abandoned_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }
}
