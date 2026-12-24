<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'tenant_id',
    'user_id',
    'status',
    'invited_by',
    'joined_at',
    'expires_at',
    'account_expires_at',
    'force_password_change',
])]
class TenantMembership extends Model
{
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'expires_at' => 'datetime',
            'account_expires_at' => 'datetime',
            'force_password_change' => 'boolean',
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

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(TenantUserProfile::class, 'user_id', 'user_id')
            ->where('tenant_id', $this->tenant_id);
    }
}
