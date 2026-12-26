<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerAddress extends Model
{
    protected $fillable = ['tenant_id','company_id','customer_id','address_type','address_line_1','address_line_2','city','district','province','postal_code','country','is_default'];
    protected function casts(): array { return ['is_default'=>'boolean']; }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
