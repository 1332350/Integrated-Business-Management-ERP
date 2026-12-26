<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'tenant_id',
    'user_id',
    'email',
    'token_hash',
    'invited_by',
    'expires_at',
    'accepted_at',
    'revoked_at',
])]
#[Hidden(['token_hash', 'plain_token'])]
class UserInvitation extends Model
{
    public ?string $plainTokenForCreation = null;
    public ?string $invitationUrlForCreation = null;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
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

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_invitation_roles', 'invitation_id', 'role_id')
            ->withPivot(['tenant_id', 'assigned_by'])
            ->withTimestamps();
    }
}
