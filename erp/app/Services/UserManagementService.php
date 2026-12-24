<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserProfile;
use App\Models\User;
use App\Models\UserSecuritySetting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array{employee_code?: ?string, department?: ?string, designation?: ?string, account_expires_at?: ?string}  $attributes
     */
    public function updateProfile(Tenant $tenant, User $actor, User $target, array $attributes): TenantUserProfile
    {
        $this->authorizeMember($tenant, $actor, $target, 'users.edit');

        return DB::transaction(function () use ($tenant, $actor, $target, $attributes): TenantUserProfile {
            $membership = $this->membership($tenant, $target, true);
            $oldValues = [
                'employee_code' => $membership->profile?->employee_code,
                'department' => $membership->profile?->department,
                'designation' => $membership->profile?->designation,
                'account_expires_at' => $membership->account_expires_at?->toIso8601String(),
            ];

            if ($membership->status === 'active' && isset($attributes['account_expires_at']) && $membership->account_expires_at?->toDateString() !== $attributes['account_expires_at']) {
                $this->protectFinalOwner($tenant, $target, $attributes['account_expires_at']);
            }

            $membership->account_expires_at = $attributes['account_expires_at'] ?? null;
            $membership->save();

            $profile = TenantUserProfile::query()->updateOrCreate([
                'tenant_id' => $tenant->id,
                'user_id' => $target->id,
            ], [
                'employee_code' => $attributes['employee_code'] ?? null,
                'department' => $attributes['department'] ?? null,
                'designation' => $attributes['designation'] ?? null,
            ]);

            $this->audit->record($tenant, $actor, 'user.updated', 'users', $target, $oldValues, [
                ...$attributes,
            ]);

            return $profile;
        });
    }

    public function changeStatus(Tenant $tenant, User $actor, User $target, string $status, ?string $reason = null): void
    {
        if (! in_array($status, ['active', 'inactive', 'suspended'], true)) {
            throw ValidationException::withMessages(['status' => 'The selected account status is not supported.']);
        }
        $permission = match ($status) {
            'active' => 'users.activate',
            'inactive' => 'users.deactivate',
            'suspended' => 'users.suspend',
        };
        $this->authorizeMember($tenant, $actor, $target, $permission);

        DB::transaction(function () use ($tenant, $actor, $target, $status, $reason): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $membership = $this->membership($tenant, $target, true);
            $oldStatus = $membership->status;

            if ($oldStatus === 'invited') {
                throw ValidationException::withMessages([
                    'status' => 'Pending invitations must be accepted before changing account status.',
                ]);
            }
            if ($oldStatus === $status) {
                return;
            }

            if ($oldStatus === 'active' && $status !== 'active') {
                $this->protectFinalOwner($tenant, $target);
            }

            $membership->status = $status;
            $membership->save();
            $this->audit->record($tenant, $actor, 'user.'.($status === 'active' ? 'activated' : $status), 'users', $target, [
                'status' => $oldStatus,
            ], [
                'status' => $status,
            ], $reason);
        });
    }

    public function setManualLock(Tenant $tenant, User $actor, User $target, bool $locked, ?string $reason = null): void
    {
        $this->authorizeMember($tenant, $actor, $target, 'users.suspend');

        DB::transaction(function () use ($tenant, $actor, $target, $locked, $reason): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $membership = $this->membership($tenant, $target, true);
            $settings = UserSecuritySetting::query()->firstOrCreate(['user_id' => $target->id]);
            $oldLocked = (bool) $settings->is_manually_locked;
            if ($oldLocked === $locked) {
                return;
            }
            if ($locked && $membership->status === 'active') {
                $this->protectFinalOwner($tenant, $target);
            }

            $settings->is_manually_locked = $locked;
            $settings->save();
            $this->audit->record($tenant, $actor, $locked ? 'user.locked' : 'user.unlocked', 'users', $target, [
                'is_manually_locked' => $oldLocked,
            ], [
                'is_manually_locked' => $locked,
            ], $reason);
        });
    }

    public function sendPasswordReset(Tenant $tenant, User $actor, User $target): string
    {
        $this->authorizeMember($tenant, $actor, $target, 'users.reset_password');
        $this->audit->record($tenant, $actor, 'user.password_reset.requested', 'users', $target);

        return Password::sendResetLink(['email' => $target->email]);
    }

    private function authorizeMember(Tenant $tenant, User $actor, User $target, string $permission): void
    {
        if (! $this->permissions->allows($actor, $tenant, $permission)) {
            throw new AuthorizationException('You are not authorized to manage users in this workspace.');
        }

        $this->membership($tenant, $target);
    }

    private function membership(Tenant $tenant, User $target, bool $lock = false): TenantMembership
    {
        $query = TenantMembership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $target->id);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function protectFinalOwner(Tenant $tenant, User $target, ?string $newExpiry = null): void
    {
        $targetIsOwner = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $target->id)
            ->where('roles.is_owner_role', true)
            ->where('roles.is_active', true)
            ->exists();

        if (! $targetIsOwner) {
            return;
        }

        $otherActiveOwnerExists = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->join('tenant_memberships', function ($join): void {
                $join->on('tenant_memberships.tenant_id', '=', 'user_roles.tenant_id')
                    ->on('tenant_memberships.user_id', '=', 'user_roles.user_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', '!=', $target->id)
            ->where('roles.is_owner_role', true)
            ->where('roles.is_active', true)
            ->where('tenant_memberships.status', 'active')
            ->where(fn ($query) => $query->whereNull('tenant_memberships.expires_at')->orWhere('tenant_memberships.expires_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('tenant_memberships.account_expires_at')->orWhere('tenant_memberships.account_expires_at', '>', now()))
            ->exists();

        if (! $otherActiveOwnerExists) {
            throw ValidationException::withMessages([
                'status' => 'A tenant must retain at least one active, unexpired Company Owner.',
            ]);
        }

        if ($newExpiry !== null && Carbon::parse($newExpiry)->isPast()) {
            throw ValidationException::withMessages([
                'account_expires_at' => 'A Company Owner account cannot expire immediately without another active owner.',
            ]);
        }
    }
}
