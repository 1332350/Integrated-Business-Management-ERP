<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserLoginHistory;
use App\Models\UserSecuritySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoginAttemptService
{
    public function __construct(private readonly Request $request) {}

    public function isLocked(User $user): bool
    {
        $settings = $user->securitySettings;

        return (bool) ($settings?->is_manually_locked ?? false)
            || ($settings?->locked_until !== null && $settings->locked_until->isFuture());
    }

    public function failed(?User $user, string $email, string $event): void
    {
        if ($user) {
            DB::transaction(function () use ($user, $email, $event): void {
                DB::table('user_security_settings')->insertOrIgnore([
                    'user_id' => $user->id,
                    'failed_login_attempts' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $settings = UserSecuritySetting::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                if (! $settings->is_manually_locked && ($settings->locked_until === null || ! $settings->locked_until->isFuture())) {
                    $failedAttempts = min((int) $settings->failed_login_attempts + 1, 65535);
                    DB::table('user_security_settings')->where('user_id', $user->id)->update([
                        'failed_login_attempts' => $failedAttempts,
                        'locked_until' => $failedAttempts >= 5 ? now()->addMinutes(15) : null,
                        'updated_at' => now(),
                    ]);
                }

                $this->recordForMemberships($user, $email, false, $event);
            });

            return;
        }

        $this->record(null, null, $email, false, $event);
    }

    public function succeeded(User $user): void
    {
        DB::transaction(function () use ($user): void {
            DB::table('user_security_settings')->insertOrIgnore([
                'user_id' => $user->id,
                'failed_login_attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            UserSecuritySetting::query()->where('user_id', $user->id)->update([
                'failed_login_attempts' => 0,
                'locked_until' => null,
                'updated_at' => now(),
            ]);

            $this->recordForMemberships($user, $user->email, true, 'authenticated');
        });
    }

    private function recordForMemberships(User $user, string $email, bool $succeeded, string $event): void
    {
        $tenantIds = $user->tenantMemberships()->pluck('tenant_id');

        if ($tenantIds->isEmpty()) {
            $this->record(null, $user, $email, $succeeded, $event);

            return;
        }

        foreach ($tenantIds as $tenantId) {
            $this->record(Tenant::query()->find($tenantId), $user, $email, $succeeded, $event);
        }
    }

    private function record(?Tenant $tenant, ?User $user, string $email, bool $succeeded, string $event): void
    {
        UserLoginHistory::query()->create([
            'tenant_id' => $tenant?->id,
            'user_id' => $user?->id,
            'email' => $email,
            'succeeded' => $succeeded,
            'event' => $event,
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
            'occurred_at' => now(),
        ]);
    }
}
