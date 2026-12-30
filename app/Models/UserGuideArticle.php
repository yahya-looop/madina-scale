<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserGuideArticle extends Model
{
    protected $fillable = [
        'title', 'slug', 'excerpt', 'chapter', 'menu_label', 'menu_path',
        'blocks', 'search_text', 'sort_order', 'estimated_read_minutes',
        'status', 'published_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'published_at' => 'datetime'];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_guide_article_role', 'article_id', 'role_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(UserGuideRevision::class, 'article_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
