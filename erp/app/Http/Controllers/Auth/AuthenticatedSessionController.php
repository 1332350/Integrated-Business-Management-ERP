<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\TenantContextService;
use App\Services\UserSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, TenantContextService $tenants): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($user->platformRoles()->where('is_active', true)->exists()) {
            return redirect()->intended(route('platform.dashboard'));
        }

        $availableTenants = $tenants->availableFor($user);
        if ($availableTenants->isEmpty() && $user->is_admin && ! $user->tenantMemberships()->exists()) {
            return redirect()->intended(route('erp.dashboard'));
        }
        if ($availableTenants->count() === 1) {
            $tenants->select($user, (int) $availableTenants->first()->id);

            return redirect()->intended(route('tenant.dashboard'));
        }

        return redirect()->intended(route('tenant.context.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function destroyAll(Request $request, UserSessionService $sessions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $sessions->revokeAllForUser($user, 'User requested logout from all devices.');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'All active sessions have been signed out.');
    }
}
