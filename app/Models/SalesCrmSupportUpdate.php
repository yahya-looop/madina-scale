<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCrmSupportUpdate extends Model
{
    protected $fillable = ['ticket_id', 'user_id', 'event', 'note', 'meta'];
    protected function casts(): array { return ['meta' => 'array']; }
    public function ticket(): BelongsTo { return $this->belongsTo(SalesCrmSupportTicket::class, 'ticket_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
