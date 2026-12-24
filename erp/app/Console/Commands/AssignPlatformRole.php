<?php

namespace App\Console\Commands;

use App\Models\PlatformRole;
use App\Models\User;
use App\Services\AuditService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Console\Command;

class AssignPlatformRole extends Command
{
    protected $signature = 'erp:assign-platform-role {email} {role_code}';

    protected $description = 'Explicitly grant a seeded platform role to an existing user';

    public function handle(AuditService $audit): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $roleCode = trim((string) $this->argument('role_code'));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error('The platform user account must already exist.');

            return self::FAILURE;
        }

        app(ErpAccessControlSeeder::class)->run();
        $role = PlatformRole::query()->where('code', $roleCode)->where('is_active', true)->first();

        if (! $role) {
            $this->error('The requested active platform role is not available.');

            return self::FAILURE;
        }

        $alreadyAssigned = $user->platformRoles()->whereKey($role->id)->exists();

        if (! $alreadyAssigned) {
            $user->platformRoles()->attach($role->id, ['assigned_by' => null]);
            $audit->record(null, null, 'platform.role.assigned', 'platform_users', $user, null, [
                'role_code' => $role->code,
            ]);
        }

        $this->info("Platform role {$role->code} assigned to the explicitly named user.");

        return self::SUCCESS;
    }
}
