<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'customer_code', 'name', 'phone', 'email', 'password', 'phone_verified_at',
        'company_name', 'address_line', 'area', 'district', 'division',
        'postal_code', 'notes', 'status',
    ];

    protected $hidden = ['password', 'remember_token', 'normalized_phone', 'normalized_email'];

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $identities = app(\App\Services\CustomerIdentityService::class);
            $customer->normalized_phone = $identities->normalizePhone($customer->phone);
            $customer->normalized_email = $identities->normalizeEmail($customer->email);
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'phone_verified_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<CustomerGroup, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_group_memberships')->withTimestamps();
    }

    /** @return HasMany<SalesOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class, 'customer_id');
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'customer_id');
    }

    /** @return HasMany<MessageConversation, $this> */
    public function supportConversations(): HasMany
    {
        return $this->hasMany(MessageConversation::class, 'customer_id');
    }

    /** @return HasMany<FinancialTransaction, $this> */
    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'customer_id');
    }

    /** @param Builder<Customer> $query
     *  @return Builder<Customer>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return $query->where(function (Builder $q) use ($escaped): void {
            $q->where('customer_code', 'like', "%{$escaped}%")
                ->orWhere('name', 'like', "%{$escaped}%")
                ->orWhere('phone', 'like', "%{$escaped}%")
                ->orWhere('email', 'like', "%{$escaped}%")
                ->orWhere('company_name', 'like', "%{$escaped}%");
        });
    }
}
