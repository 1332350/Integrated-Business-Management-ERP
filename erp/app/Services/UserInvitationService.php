<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserProfile;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\UserSecuritySetting;
use App\Models\Permission;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserInvitationService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly RoleService $roles,
        private readonly AuditService $audit,
        private readonly PasswordLifecycleService $passwordLifecycle,
    ) {}

    /**
     * @param  array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     display_name?: ?string,
     *     mobile_number?: ?string,
     *     employee_code?: ?string,
     *     department?: ?string,
     *     designation?: ?string,
     *     role_ids: list<int>,
     *     account_expires_at?: ?string
     * }  $attributes
     */
    public function invite(Tenant $tenant, User $actor, array $attributes): UserInvitation
    {
        $this->authorize($actor, $tenant, 'users.create');
        $email = mb_strtolower(trim($attributes['email']));
        $roleIds = array_values(array_unique(array_map('intval', $attributes['role_ids'] ?? [])));

        $roles = Role::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $roleIds)
            ->get();

        if ($roles->count() !== count($roleIds)) {
            throw ValidationException::withMessages([
                'role_ids' => 'One or more selected roles are not part of this workspace.',
            ]);
        }

        foreach ($roles as $role) {
            $this->roles->assertCanAssignRole($tenant, $actor, $role);
        }

        return $this->createInvitation($tenant, $actor, $attributes, $roles, 'user.invitation.sent');
    }

    /**
     * @param  array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     display_name?: ?string,
     *     mobile_number?: ?string,
     *     employee_code?: ?string,
     *     department?: ?string,
     *     designation?: ?string,
     *     account_expires_at?: ?string
     * }  $attributes
     */
    public function inviteInitialOwner(Tenant $tenant, User $actor, array $attributes, Role $ownerRole): UserInvitation
    {
        $isPlatformSuperAdmin = $actor->platformRoles()
            ->where('platform_roles.code', 'platform-super-admin')
            ->where('platform_roles.is_active', true)
            ->exists();
        if (! $isPlatformSuperAdmin) {
            throw new AuthorizationException('Only a Platform Super Admin can invite the initial Company Owner.');
        }
        if ($ownerRole->tenant_id !== $tenant->id || ! $ownerRole->is_owner_role || ! $ownerRole->is_active) {
            throw new AuthorizationException('The initial Company Owner role is invalid for this tenant.');
        }

        return DB::transaction(function () use ($tenant, $actor, $attributes, $ownerRole): UserInvitation {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $ownerRole = Role::query()->where('tenant_id', $tenant->id)
                ->whereKey($ownerRole->id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! $ownerRole->is_owner_role || ! $ownerRole->is_active) {
                throw new AuthorizationException('The initial Company Owner role is invalid for this tenant.');
            }
            if ($tenant->status !== 'active'
                || ! $tenant->companies()->whereHas('branches', fn ($query) => $query
                    ->where('branch_type', 'head_office')->where('is_active', true))->exists()) {
                throw ValidationException::withMessages([
                    'owner' => 'An active tenant Company Profile and Head Office are required before inviting its owner.',
                ]);
            }
            $email = mb_strtolower(trim($attributes['email']));
            $existingUser = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if ($existingUser?->platformRoles()->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'A platform account cannot also be provisioned as the initial Company Owner.',
                ]);
            }

            $assignedOwner = DB::table('user_roles')
                ->where('tenant_id', $tenant->id)
                ->where('role_id', $ownerRole->id)
                ->exists();
            if ($assignedOwner) {
                throw ValidationException::withMessages([
                    'email' => 'This tenant already has an assigned Company Owner.',
                ]);
            }

            if ($existingUser) {
                $membership = TenantMembership::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $existingUser->id)
                    ->lockForUpdate()
                    ->first();
                $hasPendingOwnerInvitation = $membership?->status === 'invited'
                    && UserInvitation::query()
                        ->where('tenant_id', $tenant->id)
                        ->where('user_id', $existingUser->id)
                        ->whereNull('accepted_at')
                        ->whereNull('revoked_at')
                        ->whereHas('roles', fn ($query) => $query->where('roles.id', $ownerRole->id))
                        ->exists();
                if ($membership && ! $hasPendingOwnerInvitation) {
                    throw ValidationException::withMessages([
                        'email' => 'This account already has a membership in the tenant and cannot be used for initial owner onboarding.',
                    ]);
                }
            }

            return $this->createInvitation(
                $tenant,
                $actor,
                [...$attributes, 'email' => $email],
                new Collection([$ownerRole]),
                'tenant.initial_owner.invited',
            );
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  Collection<int, Role>  $roles
     */
    private function createInvitation(
        Tenant $tenant,
        User $actor,
        array $attributes,
        Collection $roles,
        string $auditAction,
    ): UserInvitation {
        $roleIds = $roles->modelKeys();
        $email = mb_strtolower(trim($attributes['email']));
        $plainToken = bin2hex(random_bytes(32));
        $invitation = DB::transaction(function () use ($tenant, $actor, $attributes, $email, $roleIds, $plainToken, $auditAction): UserInvitation {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

            if (! $user) {
                $user = User::query()->create([
                    'name' => trim(($attributes['display_name'] ?? '') ?: $attributes['first_name'].' '.$attributes['last_name']),
                    'email' => $email,
                    'password' => Str::random(64),
                ]);
            }

            $membership = TenantMembership::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($membership?->status === 'active' || $membership?->status === 'suspended') {
                throw ValidationException::withMessages([
                    'email' => 'This email already has an active or suspended membership in the workspace.',
                ]);
            }

            $membership ??= new TenantMembership([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
            ]);
            $membership->fill([
                'status' => 'invited',
                'invited_by' => $actor->id,
                'expires_at' => null,
                'account_expires_at' => $attributes['account_expires_at'] ?? null,
                'force_password_change' => true,
            ]);
            $membership->save();

            $user->profile()->updateOrCreate([], [
                'first_name' => $attributes['first_name'],
                'last_name' => $attributes['last_name'],
                'display_name' => $attributes['display_name'] ?? null,
                'mobile_number' => $attributes['mobile_number'] ?? null,
            ]);
            TenantUserProfile::query()->updateOrCreate([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
            ], [
                'employee_code' => $attributes['employee_code'] ?? null,
                'department' => $attributes['department'] ?? null,
                'designation' => $attributes['designation'] ?? null,
            ]);

            UserInvitation::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $user->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $invitation = UserInvitation::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'email' => $email,
                'token_hash' => hash('sha256', $plainToken),
                'invited_by' => $actor->id,
                'expires_at' => now()->addHours(max(1, (int) config('invitations.expiry_hours', 24))),
            ]);

            $pivotRows = [];
            foreach ($roleIds as $roleId) {
                $pivotRows[] = [
                    'invitation_id' => $invitation->id,
                    'tenant_id' => $tenant->id,
                    'role_id' => $roleId,
                    'assigned_by' => $actor->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            if ($pivotRows !== []) {
                DB::table('user_invitation_roles')->insert($pivotRows);
            }

            $companyId = isset($attributes['company_id']) ? (int) $attributes['company_id'] : null;
            $pendingPermissionRows = [];
            $branchPermissions = (array) ($attributes['branch_permissions'] ?? []);
            foreach ($branchPermissions as $branchId => $permissionIds) {
                $branch = Branch::query()->with('company')
                    ->whereKey((int) $branchId)
                    ->where('is_active', true)
                    ->first();
                if (! $branch
                    || (int) $branch->company?->tenant_id !== (int) $tenant->id
                    || ($companyId !== null && (int) $branch->company_id !== $companyId)) {
                    throw ValidationException::withMessages([
                        'branch_permissions' => 'A selected branch is outside the tenant or selected company.',
                    ]);
                }

                foreach (array_unique(array_map('intval', (array) $permissionIds)) as $permissionId) {
                    $permission = Permission::query()
                        ->where('scope', 'tenant')
                        ->where('is_owner_protected', false)
                        ->whereKey($permissionId)
                        ->first();
                    if (! $permission) {
                        throw ValidationException::withMessages([
                            'branch_permissions' => 'A selected permission is invalid or protected.',
                        ]);
                    }
                    if (! $this->permissions->allows($actor, $tenant, $permission->code)) {
                        throw ValidationException::withMessages([
                            'branch_permissions' => 'You cannot grant a permission you do not hold.',
                        ]);
                    }
                    $pendingPermissionRows[] = [
                        'invitation_id' => $invitation->id,
                        'tenant_id' => $tenant->id,
                        'company_id' => $branch->company_id,
                        'branch_id' => $branch->id,
                        'permission_id' => $permission->id,
                        'effect' => 'allow',
                        'granted_by' => $actor->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
            if ($pendingPermissionRows !== []) {
                DB::table('user_invitation_permission_assignments')->insert($pendingPermissionRows);
            }

            $this->audit->record($tenant, $actor, $auditAction, 'users', $user, null, [
                'email' => $email,
                'role_ids' => $roleIds,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]);

            $invitation->plainTokenForCreation = $plainToken;
            $invitation->invitationUrlForCreation = route('user-invitations.accept', ['token' => $plainToken]);

            return $invitation;
        });

        return $invitation;
    }

    public function accept(string $plainToken, string $password): User
    {
        $tokenHash = hash('sha256', $plainToken);

        return DB::transaction(function () use ($tokenHash, $password): User {
            $invitation = UserInvitation::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $invitation || $invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is invalid or has expired.',
                ]);
            }
            if (! hash_equals($invitation->token_hash, $tokenHash)) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is invalid or has expired.',
                ]);
            }
            if ($invitation->tenant->status !== 'active') {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is invalid or has expired.',
                ]);
            }

            $user = User::query()->lockForUpdate()->findOrFail($invitation->user_id);
            if (mb_strtolower($user->email) !== mb_strtolower($invitation->email)) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is invalid or has expired.',
                ]);
            }

            $membership = TenantMembership::query()
                ->where('tenant_id', $invitation->tenant_id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->status !== 'invited' || $membership->account_expires_at?->isPast()) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is invalid or has expired.',
                ]);
            }

            $roles = $invitation->roles()->where('roles.is_active', true)->get();
            if ($roles->count() !== $invitation->roles()->count()) {
                throw ValidationException::withMessages([
                    'token' => 'The assigned workspace roles are no longer available. Contact the workspace administrator.',
                ]);
            }

            $user->forceFill([
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $membership->fill([
                'status' => 'active',
                'joined_at' => now(),
                'force_password_change' => false,
            ])->save();

            $existingRoleIds = DB::table('user_roles')
                ->where('tenant_id', $invitation->tenant_id)
                ->where('user_id', $user->id)
                ->pluck('role_id')
                ->all();
            $pivotRows = [];
            foreach ($roles as $role) {
                if (in_array($role->id, $existingRoleIds, true)) {
                    continue;
                }
                $pivotRows[] = [
                    'tenant_id' => $invitation->tenant_id,
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'assigned_by' => $invitation->invited_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            if ($pivotRows !== []) {
                DB::table('user_roles')->insert($pivotRows);
            }

            $pendingAssignments = DB::table('user_invitation_permission_assignments')
                ->where('invitation_id', $invitation->id)
                ->lockForUpdate()
                ->get();
            $assignmentRows = [];
            foreach ($pendingAssignments as $assignment) {
                $assignmentRows[] = [
                    'tenant_id' => $assignment->tenant_id,
                    'company_id' => $assignment->company_id,
                    'user_id' => $user->id,
                    'branch_id' => $assignment->branch_id,
                    'permission_id' => $assignment->permission_id,
                    'effect' => $assignment->effect,
                    'granted_by' => $assignment->granted_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            if ($assignmentRows !== []) {
                foreach ($assignmentRows as $assignmentRow) {
                    DB::table('user_branch_permission_assignments')->updateOrInsert([
                        'tenant_id' => $assignmentRow['tenant_id'],
                        'company_id' => $assignmentRow['company_id'],
                        'user_id' => $assignmentRow['user_id'],
                        'branch_id' => $assignmentRow['branch_id'],
                        'permission_id' => $assignmentRow['permission_id'],
                    ], $assignmentRow);
                }
                $this->audit->record($invitation->tenant, $user, 'user.branch_permissions.applied', 'users', $user, null, [
                    'assignment_count' => count($assignmentRows),
                ]);
            }

            UserSecuritySetting::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['password_changed_at' => now(), 'failed_login_attempts' => 0, 'locked_until' => null],
            );
            $this->passwordLifecycle->markChanged($user);
            $newInvalidatedHash = hash('sha256', bin2hex(random_bytes(32)));
            $invitation->forceFill([
                'accepted_at' => now(),
                'token_hash' => $newInvalidatedHash,
            ])->save();
            $this->audit->record($invitation->tenant, $user, 'user.invitation.accepted', 'users', $user, null, [
                'role_ids' => $roles->modelKeys(),
            ]);

            return $user;
        });
    }

    public function revoke(Tenant $tenant, User $actor, UserInvitation $invitation): void
    {
        $this->authorize($actor, $tenant, 'users.edit');

        DB::transaction(function () use ($tenant, $actor, $invitation): void {
            $invitation = UserInvitation::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($invitation->id);

            if ($invitation->accepted_at || $invitation->revoked_at) {
                throw ValidationException::withMessages([
                    'invitation' => 'Only a pending invitation can be revoked.',
                ]);
            }

            $invitation->forceFill(['revoked_at' => now()])->save();
            TenantMembership::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $invitation->user_id)
                ->where('status', 'invited')
                ->update(['status' => 'inactive', 'updated_at' => now()]);

            $this->audit->record($tenant, $actor, 'user.invitation.revoked', 'users', $invitation->user, [
                'invitation_id' => $invitation->id,
            ], null);
        });
    }

    public function revokeOwnerInvitation(Tenant $tenant, User $actor, UserInvitation $invitation): void
    {
        $isPlatformSuperAdmin = $actor->platformRoles()
            ->where('platform_roles.code', 'platform-super-admin')
            ->where('platform_roles.is_active', true)
            ->exists();
        if (! $isPlatformSuperAdmin) {
            throw new AuthorizationException('Only a Platform Super Admin can revoke the initial Company Owner invitation.');
        }

        DB::transaction(function () use ($tenant, $actor, $invitation): void {
            $invitation = UserInvitation::query()
                ->where('tenant_id', $tenant->id)
                ->whereHas('roles', fn ($query) => $query->where('roles.is_owner_role', true))
                ->lockForUpdate()
                ->findOrFail($invitation->id);

            if ($invitation->accepted_at || $invitation->revoked_at) {
                throw ValidationException::withMessages([
                    'invitation' => 'Only a pending invitation can be revoked.',
                ]);
            }

            $invitation->forceFill(['revoked_at' => now()])->save();
            TenantMembership::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $invitation->user_id)
                ->where('status', 'invited')
                ->update(['status' => 'inactive', 'updated_at' => now()]);

            $this->audit->record($tenant, $actor, 'tenant.initial_owner.revoked', 'users', $invitation->user, [
                'invitation_id' => $invitation->id,
            ], null);
        });
    }

    private function authorize(User $actor, Tenant $tenant, string $permission): void
    {
        if (! $this->permissions->allows($actor, $tenant, $permission)) {
            throw new AuthorizationException('You are not authorized to manage users in this workspace.');
        }
    }
}
