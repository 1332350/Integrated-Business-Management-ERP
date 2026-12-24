<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use App\Services\LoginAttemptService;

class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function authenticate(): void
    {
        $attempts = app(LoginAttemptService::class);
        $this->ensureIsNotRateLimited();

        $email = (string) $this->input('email');
        $candidate = User::query()->where('email', $email)->first();
        if ($candidate && $attempts->isLocked($candidate)) {
            $attempts->failed($candidate, $email, 'locked_account');
            throw $this->invalidCredentials();
        }

        $authenticated = Auth::attempt(
            $this->only('email', 'password'),
            $this->boolean('remember'),
        );

        $user = Auth::user();
        $hasTenantAccess = $user?->tenantMemberships()
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('tenant', fn (Builder $query) => $query->where('status', 'active'))
            ->exists();
        $hasPlatformAccess = $user?->platformRoles()->where('is_active', true)->exists();
        $hasMembership = $user?->tenantMemberships()->exists();
        $hasLegacyAdminAccess = $user?->is_admin && ! $hasMembership;
        if (! $authenticated || (! $hasLegacyAdminAccess && ! $hasTenantAccess && ! $hasPlatformAccess)) {
            Auth::logout();
            $attempts->failed($candidate, $email, $authenticated ? 'unauthorized_account' : 'invalid_credentials');
            RateLimiter::hit($this->throttleKey(), 60);

            throw $this->invalidCredentials();
        }

        $attempts->succeeded($user);
        RateLimiter::clear($this->throttleKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        Event::dispatch(new Lockout($this));
        $user = User::query()->where('email', (string) $this->input('email'))->first();
        app(LoginAttemptService::class)->failed($user, (string) $this->input('email'), 'rate_limited');

        throw ValidationException::withMessages([
            'email' => 'Too many sign-in attempts. Please try again in '.RateLimiter::availableIn($this->throttleKey()).' seconds.',
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->input('email')).'|'.$this->ip());
    }

    private function invalidCredentials(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => 'These credentials do not match an administrator account.',
        ]);
    }
}
