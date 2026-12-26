<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerCreditProfile extends Model
{
    protected $fillable=['tenant_id','company_id','customer_id','credit_limit','payment_terms','status','credit_hold'];
    protected function casts(): array{return ['credit_limit'=>'decimal:2','credit_hold'=>'boolean'];}
    public function customer(): BelongsTo{return $this->belongsTo(Customer::class);}
}
