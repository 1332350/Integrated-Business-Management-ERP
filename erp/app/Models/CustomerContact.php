<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerContact extends Model
{
    protected $fillable = ['tenant_id','company_id','customer_id','name','designation','department','email','telephone','mobile','is_primary','is_billing','is_decision_maker','is_active'];
    protected function casts(): array { return ['is_primary'=>'boolean','is_billing'=>'boolean','is_decision_maker'=>'boolean','is_active'=>'boolean']; }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
