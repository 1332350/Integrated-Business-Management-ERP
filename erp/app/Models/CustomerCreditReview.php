<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerCreditReview extends Model
{
    protected $fillable=['tenant_id','company_id','customer_id','previous_limit','new_limit','reason','requested_by','approved_by','approval_status','approved_at'];
    protected function casts(): array{return ['previous_limit'=>'decimal:2','new_limit'=>'decimal:2','approved_at'=>'datetime'];}
    public function requestedBy(): BelongsTo { return $this->belongsTo(User::class,'requested_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(User::class,'approved_by'); }
}
