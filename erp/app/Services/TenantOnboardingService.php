<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantOnboardingService
{
    public function __construct(
        private readonly TenantProvisioningService $provisioning,
        private readonly UserInvitationService $invitations,
    ) {}

    /**
     * @param  array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     display_name: string
     * }  $attributes
     */
    public function inviteInitialOwner(Tenant $tenant, User $actor, array $attributes): UserInvitation
    {
        $isPlatformSuperAdmin = $actor->platformRoles()
            ->where('platform_roles.code', 'platform-super-admin')
            ->where('platform_roles.is_active', true)
            ->exists();
        if (! $isPlatformSuperAdmin) {
            throw new AuthorizationException('Only a Platform Super Admin can provision the initial Company Owner.');
        }
        if ($tenant->status !== 'active') {
            throw ValidationException::withMessages([
                'tenant' => 'Activate the tenant before inviting its Company Owner.',
            ]);
        }

        $company = $tenant->companies()->first();
        if (! $company || ! $company->headOffice()->exists()) {
            throw ValidationException::withMessages([
                'owner' => 'Create the Company Profile and Head Office before inviting the Company Owner.',
            ]);
        }
        $existingUser = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($attributes['email']))])
            ->first();
        if ($existingUser && DB::table('platform_role_user')->where('user_id', $existingUser->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'A platform account cannot also be provisioned as the initial Company Owner.',
            ]);
        }

        $ownerRole = $this->provisioning->ensureOwnerRole($tenant, $actor);

        return $this->invitations->inviteInitialOwner($tenant, $actor, $attributes, $ownerRole);
    }
}
