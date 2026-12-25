<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CustomerSegment extends Model
{
    protected $fillable = ['name', 'description', 'rules', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (CustomerSegment $segment): void {
            if (blank($segment->slug)) {
                $segment->slug = static::uniqueSlug($segment->name);
            }
        });

        static::updating(function (CustomerSegment $segment): void {
            if ($segment->isDirty('name') && ! $segment->isDirty('slug')) {
                $segment->slug = static::uniqueSlug($segment->name, $segment->getKey());
            }
        });
    }

    private static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'customer-segment';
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
}
