<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerActivity extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'customer_id', 'actor_id', 'activity_type', 'activity_date', 'assigned_to', 'summary', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'activity_date' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
