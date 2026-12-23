<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class MakeAdmin extends Command
{
    protected $signature = 'erp:make-admin {email} {--name=}';

    protected $description = 'Create or promote an administrator account';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $name = $this->option('name') ?: $user->name ?: $this->ask('Administrator name');
        $password = $this->secret('Administrator password');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:12'],
            ],
        );

        if ($validator->fails() || ! is_string($passwordConfirmation) || ! hash_equals((string) $password, $passwordConfirmation)) {
            $this->error($validator->errors()->first() ?: 'The password confirmation did not match.');

            return self::FAILURE;
        }

        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_admin' => true,
        ])->save();

        $this->info("Administrator account ready for {$email}.");

        return self::SUCCESS;
    }
}
