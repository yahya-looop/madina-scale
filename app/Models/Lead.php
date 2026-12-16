<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Lead $lead): void {
            $lead->normalized_phone = app(\App\Services\CustomerIdentityService::class)
                ->normalizePhone($lead->phone);
        });
    }

    protected $hidden = ['normalized_phone'];

    protected $fillable = [
        'lead_code', 'name', 'phone', 'normalized_phone', 'alternate_phone', 'email', 'address_line',
        'area', 'district', 'division', 'source', 'source_detail', 'marketing_campaign_id', 'landing_page_url', 'marketing_consent', 'marketing_consent_at', 'consent_source', 'customer_type',
        'interested_product', 'status', 'last_contact_outcome', 'interest_level',
        'notes', 'next_follow_up_at', 'assigned_to', 'customer_id', 'converted_order_id',
        'created_by', 'updated_by', 'location_id', 'owner_id',
    ];

    protected function casts(): array
    {
        return ['next_follow_up_at' => 'datetime', 'marketing_consent' => 'boolean', 'marketing_consent_at' => 'datetime'];
    }

    /** @return HasMany<LeadAssignmentHistory, $this> */
    public function assignmentHistory(): HasMany
    {
        return $this->hasMany(LeadAssignmentHistory::class)->latest();
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<LeadActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest('occurred_at');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<MarketingCampaign, $this> */
    public function marketingCampaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'converted_order_id');
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return $query->where(function (Builder $q) use ($escaped): void {
            $q->where('lead_code', 'like', "%{$escaped}%")
                ->orWhere('name', 'like', "%{$escaped}%")
                ->orWhere('phone', 'like', "%{$escaped}%")
                ->orWhere('area', 'like', "%{$escaped}%")
                ->orWhere('district', 'like', "%{$escaped}%")
                ->orWhere('interested_product', 'like', "%{$escaped}%");
        });
    }
}
