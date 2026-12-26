<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function createdBranches(): HasMany
    {
        return $this->hasMany(Branch::class, 'created_by');
    }

    public function updatedBranches(): HasMany
    {
        return $this->hasMany(Branch::class, 'updated_by');
    }

    public function tenantMemberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function tenantProfiles(): HasMany
    {
        return $this->hasMany(TenantUserProfile::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(UserLoginHistory::class);
    }

    public function securitySettings(): HasOne
    {
        return $this->hasOne(UserSecuritySetting::class, 'user_id', 'id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    public function branchAccess(): HasMany
    {
        return $this->hasMany(UserBranchAccess::class);
    }

    public function warehouseAccess(): HasMany
    {
        return $this->hasMany(UserWarehouseAccess::class);
    }

    public function accessPolicies(): HasMany
    {
        return $this->hasMany(UserAccessPolicy::class);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_memberships')
            ->withPivot(['status', 'invited_by', 'joined_at', 'expires_at'])
            ->withTimestamps();
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class, 'user_id', 'id');
    }

    public function platformRoles(): BelongsToMany
    {
        return $this->belongsToMany(PlatformRole::class, 'platform_role_user')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function rolesForTenant(Tenant $tenant): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['tenant_id', 'assigned_by'])
            ->wherePivot('tenant_id', $tenant->id)
            ->withTimestamps();
    }
}
