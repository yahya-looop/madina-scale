<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderRevenueRecognition extends Model
{
    protected $fillable = [
        'sales_order_id', 'sales_order_shipment_id', 'journal_entry_id',
        'recognized_amount', 'revenue_amount', 'tax_amount',
        'customer_advance_applied', 'courier_cod_receivable',
        'accounts_receivable', 'recognized_at',
    ];

    protected function casts(): array
    {
        return [
            'recognized_amount' => 'decimal:2',
            'revenue_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'customer_advance_applied' => 'decimal:2',
            'courier_cod_receivable' => 'decimal:2',
            'accounts_receivable' => 'decimal:2',
            'recognized_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderShipment::class, 'sales_order_shipment_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
