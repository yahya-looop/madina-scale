<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesTaxRate extends Model
{
    protected $fillable = [
        'code', 'name', 'rate', 'rate_percent', 'tax_behavior', 'product_category_id',
        'is_default', 'is_active', 'effective_from', 'effective_to',
        'financial_account_id', 'description', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'rate_percent' => 'decimal:4',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function taxLines(): HasMany
    {
        return $this->hasMany(SalesOrderTaxLine::class);
    }
}
