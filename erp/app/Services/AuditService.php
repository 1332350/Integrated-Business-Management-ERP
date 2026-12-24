<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditService
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        ?Tenant $tenant,
        ?User $actor,
        string $action,
        string $module,
        ?Model $target = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'tenant_id' => $tenant?->id,
            'actor_user_id' => $actor?->id,
            'target_user_id' => $target instanceof User ? $target->id : null,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'action' => $action,
            'module' => $module,
            'old_values' => $this->redact($oldValues),
            'new_values' => $this->redact($newValues),
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $redacted = [];

        foreach ($values as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, [
                'password',
                'password_confirmation',
                'remember_token',
                'secret',
                'token',
                'token_hash',
                'two_factor_secret',
            ], true) || str_ends_with($normalizedKey, '_token')) {
                continue;
            }

            $redacted[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $redacted;
    }
}
