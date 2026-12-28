<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderTaxLine extends Model
{
    protected $fillable = [
        'sales_order_id', 'sales_order_item_id', 'sales_tax_rate_id',
        'rate_code', 'rate_name', 'rate_percent', 'tax_behavior',
        'taxable_amount', 'tax_amount', 'product_name', 'category_name',
    ];

    protected function casts(): array
    {
        return [
            'rate_percent' => 'decimal:4',
            'taxable_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class, 'sales_order_item_id');
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(SalesTaxRate::class, 'sales_tax_rate_id');
    }
}
