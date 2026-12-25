<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCrmFeedback extends Model
{
    protected $table = 'sales_crm_feedback';

    protected $fillable = ['sales_order_id', 'customer_id', 'called_by', 'rating', 'outcome', 'sentiment', 'feedback', 'issue_notes', 'contacted_at', 'next_follow_up_at'];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime', 'next_follow_up_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function caller(): BelongsTo { return $this->belongsTo(User::class, 'called_by'); }
}
