<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsSiteSetting extends Model
{
    protected $fillable = ['key', 'settings', 'updated_by'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
