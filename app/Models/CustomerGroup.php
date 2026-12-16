<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class CustomerGroup extends Model
{
    protected $fillable = ['name','description','color','is_active','created_by'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function customers(): BelongsToMany { return $this->belongsToMany(Customer::class, 'customer_group_memberships')->withPivot('added_by')->withTimestamps(); }
}
