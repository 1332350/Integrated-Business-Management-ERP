<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\DashboardRedirectService;
use App\Services\PasswordLifecycleService;
use App\Services\PasswordPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordLifecycleController extends Controller
{
    public function __construct(
        private readonly PasswordPolicyService $policy,
        private readonly PasswordLifecycleService $passwordLifecycle,
        private readonly AuditService $audit,
    ) {}

    public function change(): View
    {
        return view('auth.change-password', [
            'passwordExpired' => $this->passwordLifecycle->passwordExpired(Auth::user()),
        ]);
    }

    public function update(Request $request, DashboardRedirectService $dashboard): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => $this->policy->rules(),
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $user->forceFill(['password' => $validated['password']])->save();
        $this->passwordLifecycle->markChanged($user);
        $this->audit->record(null, $user, 'user.password.changed', 'users', $user);

        return $dashboard->redirect($user)->with('status', 'Password changed successfully.');
    }
}
