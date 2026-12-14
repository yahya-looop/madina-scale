<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialPeriod extends Model
{
    protected $fillable = ['name', 'period_type', 'starts_on', 'ends_on', 'status', 'closed_by', 'closed_at', 'reopened_by', 'reopened_at', 'closing_note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime', 'reopened_at' => 'datetime'];
    }

    public function closer(): BelongsTo { return $this->belongsTo(User::class, 'closed_by'); }
    public function reopener(): BelongsTo { return $this->belongsTo(User::class, 'reopened_by'); }
}
