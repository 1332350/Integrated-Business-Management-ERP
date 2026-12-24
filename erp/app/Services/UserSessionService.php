<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserSessionService
{
    public function __construct(private readonly AuditService $audit) {}

    public function mayContinue(User $user, string $sessionHash): bool
    {
        $session = UserSession::query()->where('session_hash', $sessionHash)->first();

        return $session === null || ($session->user_id === $user->id && $session->revoked_at === null);
    }

    public function track(User $user, Request $request, string $sessionHash): void
    {
        $tenantId = $this->tenantId($user, $request);
        $now = now();

        DB::table('user_sessions')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'session_hash' => $sessionHash,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $session = UserSession::query()->where('session_hash', $sessionHash)->first();
        if (! $session || $session->user_id !== $user->id || $session->revoked_at !== null) {
            return;
        }

        $staleBefore = now()->subMinutes(5);
        UserSession::query()->whereKey($session->id)->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<=', $staleBefore))
            ->update([
                'tenant_id' => $tenantId,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'last_seen_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function revoke(
        Tenant $tenant,
        User $actor,
        User $target,
        UserSession $session,
        ?string $reason = null,
    ): void {
        DB::transaction(function () use ($tenant, $actor, $target, $session, $reason): void {
            $session = UserSession::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($session->revoked_at !== null) {
                return;
            }

            $session->revoked_at = now();
            $session->save();
            $this->audit->record($tenant, $actor, 'user.session.revoked', 'users', $target, null, [
                'session_id' => $session->id,
                'last_seen_at' => $session->last_seen_at?->toISOString(),
            ], $reason);
        });
    }

    public function revokeOthers(
        Tenant $tenant,
        User $actor,
        User $target,
        string $currentSessionHash,
        ?string $reason = null,
    ): int {
        return DB::transaction(function () use ($tenant, $actor, $target, $currentSessionHash, $reason): int {
            $sessions = UserSession::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->whereNull('revoked_at')
                ->where('session_hash', '!=', $currentSessionHash)
                ->lockForUpdate()
                ->get();

            if ($sessions->isEmpty()) {
                return 0;
            }

            $revokedAt = now();
            UserSession::query()->whereIn('id', $sessions->modelKeys())->whereNull('revoked_at')
                ->update(['revoked_at' => $revokedAt, 'updated_at' => $revokedAt]);
            $this->audit->record($tenant, $actor, 'user.sessions.revoked', 'users', $target, null, [
                'session_ids' => $sessions->modelKeys(),
                'count' => $sessions->count(),
            ], $reason);

            return $sessions->count();
        });
    }

    public function revokeAllForUser(User $user, ?string $reason = null): int
    {
        return DB::transaction(function () use ($user, $reason): int {
            $sessions = UserSession::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->get();

            if ($sessions->isEmpty()) {
                return 0;
            }

            $revokedAt = now();
            UserSession::query()->whereIn('id', $sessions->modelKeys())->update([
                'revoked_at' => $revokedAt,
                'updated_at' => $revokedAt,
            ]);

            foreach ($sessions as $session) {
                $this->audit->record(
                    $session->tenant_id ? Tenant::query()->find($session->tenant_id) : null,
                    $user,
                    'user.session.logout_all',
                    'users',
                    $user,
                    null,
                    ['session_id' => $session->id],
                    $reason,
                );
            }

            return $sessions->count();
        });
    }

    private function tenantId(User $user, Request $request): ?int
    {
        $tenant = $request->attributes->get('tenant');
        if ($tenant instanceof Tenant) {
            return $tenant->id;
        }

        $tenantId = $request->session()->get('active_tenant_id');
        if (! is_numeric($tenantId)) {
            return null;
        }

        $isMember = $user->tenantMemberships()
            ->where('tenant_id', (int) $tenantId)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        return $isMember ? (int) $tenantId : null;
    }
}
