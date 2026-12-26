<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceStatusHistory extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'invoice_id', 'actor_id', 'from_status', 'to_status', 'reason'];
}
