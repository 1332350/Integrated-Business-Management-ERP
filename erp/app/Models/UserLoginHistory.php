<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'user_id', 'email', 'succeeded', 'event', 'ip_address', 'user_agent', 'occurred_at'])]
class UserLoginHistory extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'succeeded' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
