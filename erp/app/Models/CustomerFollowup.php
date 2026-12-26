<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerFollowup extends Model
{
    protected $fillable=['tenant_id','company_id','customer_id','contact_id','assigned_to','activity_type','subject','description','scheduled_at','priority','status','outcome','completed_at','next_followup_at'];
    protected function casts(): array { return ['scheduled_at'=>'datetime','completed_at'=>'datetime','next_followup_at'=>'datetime']; }
    public function customer(): BelongsTo{return $this->belongsTo(Customer::class);}
    public function contact(): BelongsTo{return $this->belongsTo(CustomerContact::class,'contact_id');}
    public function assignee(): BelongsTo{return $this->belongsTo(User::class,'assigned_to');}
}
