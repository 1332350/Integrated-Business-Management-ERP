<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantContextController extends Controller
{
    public function index(Request $request, TenantContextService $tenants): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($tenants->availableFor($user)->isEmpty()) {
            return redirect()->route('account.access');
        }

        return view('tenants.context', [
            'tenants' => $tenants->availableFor($user),
            'currentTenant' => $tenants->current($user),
        ]);
    }

    public function store(Request $request, TenantContextService $tenants): RedirectResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $tenant = $tenants->select($user, (int) $validated['tenant_id']);

        return redirect()->route('tenant.dashboard')->with('status', "Workspace switched to {$tenant->name}.");
    }
}
