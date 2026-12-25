<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class CustomerGroup extends Model
{
    protected $fillable = ['name', 'description', 'color', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (CustomerGroup $group): void {
            if (blank($group->slug)) {
                $group->slug = static::uniqueSlug($group->name);
            }
        });

        static::updating(function (CustomerGroup $group): void {
            if ($group->isDirty('name') && ! $group->isDirty('slug')) {
                $group->slug = static::uniqueSlug($group->name, $group->getKey());
            }
        });
    }

    private static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'customer-group';
        $slug = $base;
        $suffix = 2;

        while (static::query()
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '<>', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_group_memberships')
            ->withPivot('added_by')
            ->withTimestamps();
    }
}
