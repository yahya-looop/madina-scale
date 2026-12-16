<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CustomerSegment extends Model
{
    protected $fillable = ['name','description','rules','is_active','created_by'];
    protected function casts(): array { return ['rules' => 'array', 'is_active' => 'boolean']; }
}
