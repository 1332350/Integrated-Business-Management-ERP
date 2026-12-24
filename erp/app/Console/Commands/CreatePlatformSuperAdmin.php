<?php

namespace App\Console\Commands;

use App\Models\PlatformRole;
use App\Models\User;
use App\Models\UserSecuritySetting;
use App\Services\AuditService;
use App\Services\PasswordPolicyService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreatePlatformSuperAdmin extends Command
{
    protected $signature = 'platform:super-admin:create {--allow-additional}';

    protected $description = 'Securely bootstrap the first Platform Super Admin account';

    public function handle(
        PasswordPolicyService $passwordPolicy,
        AuditService $audit,
    ): int {
        app(ErpAccessControlSeeder::class)->run();

        $existingSuperAdmin = PlatformRole::query()
            ->where('code', 'platform-super-admin')
            ->where('is_active', true)
            ->whereHas('users')
            ->exists();

        if ($existingSuperAdmin && ! $this->option('allow-additional')) {
            $this->error('A Platform Super Admin already exists. Re-run with --allow-additional only to intentionally create another platform account.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Platform administrator full name'));
        $email = mb_strtolower(trim((string) $this->ask('Platform administrator email')));
        $password = $this->secret('Platform administrator password');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => $passwordPolicy->rules(),
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $role = PlatformRole::query()
            ->where('code', 'platform-super-admin')
            ->where('is_active', true)
            ->first();

        if (! $role) {
            $this->error('The platform-super-admin role is unavailable.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password, $role, $audit): void {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
                'is_admin' => false,
            ]);

            $user->platformRoles()->attach($role->id);

            UserSecuritySetting::query()->updateOrCreate([
                'user_id' => $user->id,
            ], [
                'failed_login_attempts' => 0,
                'password_changed_at' => now(),
                'password_expires_at' => now()->addDays(app(PasswordPolicyService::class)->expiryDays()),
            ]);

            $audit->record(null, null, 'platform.super_admin.created', 'platform_users', $user, null, [
                'role_code' => $role->code,
                'tenant_memberships_created' => 0,
            ]);
        });

        $this->info("Platform Super Admin account created for {$email}. No tenant membership was created.");

        return self::SUCCESS;
    }
}
