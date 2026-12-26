<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CustomerDocument extends Model
{
    protected $fillable=['tenant_id','company_id','customer_id','title','document_type','disk','path','mime_type','size','uploaded_by'];
}
