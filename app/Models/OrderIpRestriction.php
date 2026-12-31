<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderIpRestriction extends Model
{
    protected $fillable = ['ip_address', 'reason', 'status', 'starts_at', 'expires_at', 'created_by', 'released_by', 'released_at', 'release_note', 'source', 'trigger_order_count', 'detection_window_minutes'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'expires_at' => 'datetime', 'released_at' => 'datetime', 'trigger_order_count' => 'integer', 'detection_window_minutes' => 'integer'];
    }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function releaser(): BelongsTo { return $this->belongsTo(User::class, 'released_by'); }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->starts_at?->isPast() && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
