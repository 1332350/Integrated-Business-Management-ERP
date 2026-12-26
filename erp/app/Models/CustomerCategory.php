<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerCategory extends Model
{
    protected $fillable = ['tenant_id','company_id','name','code','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function customers(): HasMany { return $this->hasMany(Customer::class, 'category_id'); }
    public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
