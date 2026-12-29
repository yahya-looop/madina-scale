<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesCrmSupportTicket extends Model
{
    protected $fillable = ['ticket_number', 'sales_order_id', 'service_ticket_id', 'customer_id', 'assigned_to', 'created_by', 'category', 'priority', 'status', 'subject', 'description', 'resolution', 'resolved_at'];

    protected function casts(): array { return ['resolved_at' => 'datetime']; }
    public function serviceTicket(): BelongsTo { return $this->belongsTo(ServiceTicket::class, 'service_ticket_id'); }
    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function updates(): HasMany { return $this->hasMany(SalesCrmSupportUpdate::class, 'ticket_id')->latest('id'); }
}
