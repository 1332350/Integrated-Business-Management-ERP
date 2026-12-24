<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSecuritySetting;

class PasswordLifecycleService
{
    public function __construct(private readonly PasswordPolicyService $policy) {}

    public function requiresPasswordChange(User $user): bool
    {
        if ($user->tenantMemberships()->where('force_password_change', true)->exists()) {
            return true;
        }

        $expiry = $user->securitySettings?->password_expires_at;

        return $expiry !== null && $expiry->isPast();
    }

    public function passwordExpired(User $user): bool
    {
        $expiry = $user->securitySettings?->password_expires_at;

        return $expiry !== null && $expiry->isPast();
    }

    public function markChanged(User $user): void
    {
        $now = now();
        UserSecuritySetting::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'password_changed_at' => $now,
                'password_expires_at' => $now->copy()->addDays($this->policy->expiryDays()),
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ],
        );

        $user->tenantMemberships()->update(['force_password_change' => false, 'updated_at' => $now]);
    }
}
