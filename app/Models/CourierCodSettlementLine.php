<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierCodSettlementLine extends Model
{
    protected $fillable = [
        'courier_cod_settlement_id', 'sales_order_shipment_id', 'tracking_code',
        'invoice_reference', 'gross_cod', 'delivery_charge', 'cod_fee', 'return_charge',
        'adjustment', 'net_payable', 'match_status', 'row_hash', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'gross_cod' => 'decimal:2', 'delivery_charge' => 'decimal:2',
            'cod_fee' => 'decimal:2', 'return_charge' => 'decimal:2',
            'adjustment' => 'decimal:2', 'net_payable' => 'decimal:2', 'metadata' => 'array',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(CourierCodSettlement::class, 'courier_cod_settlement_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderShipment::class, 'sales_order_shipment_id');
    }
}
