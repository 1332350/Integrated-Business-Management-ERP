<?php

namespace App\Services;

use Illuminate\Validation\Rules\Password;

class PasswordPolicyService
{
    public function rules(bool $confirmed = true): array
    {
        $minimum = max(12, (int) config('auth.password_policy.minimum_length', 12));
        $rule = Password::min($minimum);

        if (config('auth.password_policy.require_letters', true)) {
            $rule->letters();
        }
        if (config('auth.password_policy.require_numbers', true)) {
            $rule->numbers();
        }
        if (config('auth.password_policy.require_mixed_case', false)) {
            $rule->mixedCase();
        }
        if (config('auth.password_policy.require_symbols', false)) {
            $rule->symbols();
        }

        $rules = ['required', 'string', $rule];
        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    public function expiryDays(): int
    {
        return max(1, (int) config('auth.password_policy.expire_days', 90));
    }
}
