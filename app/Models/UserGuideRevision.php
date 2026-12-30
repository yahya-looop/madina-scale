<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserGuideRevision extends Model
{
    protected $fillable = ['article_id', 'edited_by', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(UserGuideArticle::class, 'article_id');
    }
}
