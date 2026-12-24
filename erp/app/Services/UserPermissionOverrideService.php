<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserPermissionOverrideService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    public function set(
        Tenant $tenant,
        User $actor,
        User $target,
        Permission $permission,
        string $effect,
        ?string $reason,
    ): void {
        if (! $this->permissions->allows($actor, $tenant, 'permission_overrides.manage')) {
            throw new AuthorizationException('You are not authorized to manage permission overrides.');
        }
        $this->assertMembership($tenant, $target);
        if ($permission->scope !== 'tenant' || $permission->is_owner_protected) {
            throw new AuthorizationException('Protected or platform permissions cannot be overridden.');
        }
        if (! in_array($effect, ['inherit', 'allow', 'deny'], true)) {
            throw ValidationException::withMessages(['effect' => 'Select Inherit, Allow or Deny.']);
        }
        if ($effect === 'allow' && ! $this->permissions->allows($actor, $tenant, $permission->code)) {
            throw new AuthorizationException('You cannot grant a permission you do not hold.');
        }
        if ($effect !== 'inherit' && mb_strlen(trim((string) $reason)) < 10) {
            throw ValidationException::withMessages(['reason' => 'Provide a reason of at least 10 characters for permission overrides.']);
        }

        DB::transaction(function () use ($tenant, $actor, $target, $permission, $effect, $reason): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->assertMembership($tenant, $target, true);
            $override = DB::table('user_permission_overrides')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->where('permission_id', $permission->id)
                ->lockForUpdate()
                ->first();

            if ($effect === 'inherit') {
                if ($override) {
                    DB::table('user_permission_overrides')->where('id', $override->id)->delete();
                    $this->audit->record($tenant, $actor, 'user.permission_override.removed', 'users', $target, [
                        'permission_code' => $permission->code,
                        'effect' => $override->effect,
                    ], null, $reason);
                }

                return;
            }

            DB::table('user_permission_overrides')->updateOrInsert([
                'tenant_id' => $tenant->id,
                'user_id' => $target->id,
                'permission_id' => $permission->id,
            ], [
                'effect' => $effect,
                'reason' => trim((string) $reason),
                'updated_by' => $actor->id,
                'created_at' => $override?->created_at ?? now(),
                'updated_at' => now(),
            ]);
            $this->audit->record($tenant, $actor, 'user.permission_override.changed', 'users', $target, [
                'permission_code' => $permission->code,
                'effect' => $override?->effect ?? 'inherit',
            ], [
                'permission_code' => $permission->code,
                'effect' => $effect,
            ], $reason);
        });
    }

    private function assertMembership(Tenant $tenant, User $target, bool $lock = false): void
    {
        $query = TenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $query->firstOrFail();
    }
}
