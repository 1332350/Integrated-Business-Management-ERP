<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSession;
use App\Services\PermissionService;
use App\Services\UserSessionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserSessionController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly UserSessionService $sessions,
    ) {}

    public function index(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);

        return view('users.sessions', [
            'target' => $target,
            'sessions' => UserSession::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->whereNull('revoked_at')
                ->latest('last_seen_at')
                ->paginate(20),
            'currentSessionHash' => hash('sha256', $request->session()->getId()),
            'canRevoke' => $this->permissions->allows($request->user(), $tenant, 'users.sessions.revoke'),
        ]);
    }

    public function revoke(Request $request, int $user, int $session): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $target = $this->findUser($tenant, $user);
        $userSession = UserSession::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $target->id)
            ->findOrFail($session);
        $this->sessions->revoke($tenant, $this->actor($request), $target, $userSession, $validated['reason'] ?? null);

        return back()->with('status', 'Session revoked. It will be denied on its next request.');
    }

    public function revokeOthers(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $target = $this->findUser($tenant, $user);
        $count = $this->sessions->revokeOthers(
            $tenant,
            $this->actor($request),
            $target,
            hash('sha256', $request->session()->getId()),
            $validated['reason'] ?? null,
        );

        return back()->with('status', $count > 0
            ? "{$count} other session(s) revoked."
            : 'No other active sessions were found.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    private function findUser(Tenant $tenant, int $user): User
    {
        return User::query()
            ->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
    }
}
