<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierProviderLocationSetting extends Model
{
    protected $fillable = [
        'courier_provider_id', 'location_id', 'is_enabled', 'service_zones',
        'pickup_address', 'pickup_phone',
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'service_zones' => 'array'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(CourierProvider::class, 'courier_provider_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
