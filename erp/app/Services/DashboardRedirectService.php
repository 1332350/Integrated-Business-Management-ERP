<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class DashboardRedirectService
{
    public function __construct(
        private readonly TenantContextService $tenants,
        private readonly PlatformPermissionService $platformPermissions,
        private readonly PermissionService $tenantPermissions,
    ) {}

    public function redirect(?User $user): RedirectResponse
    {
        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->platformRoles()->where('is_active', true)->exists()) {
            if ($this->platformPermissions->allows($user, 'platform.dashboard.view')) {
                return redirect()->route('platform.dashboard');
            }

            if ($this->platformPermissions->allows($user, 'platform.tenants.view')) {
                return redirect()->route('platform.tenants.index');
            }

            return redirect()->route('account.access');
        }

        $availableTenants = $this->tenants->availableFor($user);

        if ($availableTenants->count() > 1) {
            return redirect()->route('tenant.context.index');
        }

        if ($availableTenants->count() === 1) {
            $tenant = $this->tenants->select($user, (int) $availableTenants->first()->id);

            if (! $tenant->companies()->exists()) {
                return redirect()->route('account.access');
            }

            if ($this->tenantPermissions->allows($user, $tenant, 'dashboard.view')) {
                return redirect()->route('tenant.dashboard');
            }

            return redirect()->route('account.access');
        }

        if (Gate::forUser($user)->allows('manage-erp-settings')) {
            return redirect()->route('erp.dashboard');
        }

        return redirect()->route('account.access');
    }

    public function redirectAfterLogin(User $user, Request $request): RedirectResponse
    {
        $intended = $request->session()->get('url.intended');
        $request->session()->forget('url.intended');

        if (is_string($intended) && $this->intendedUrlIsAuthorized($user, $request, $intended)) {
            return redirect()->to($intended);
        }

        return $this->redirect($user);
    }

    private function intendedUrlIsAuthorized(User $user, Request $request, string $intended): bool
    {
        $parts = parse_url($intended);
        if (! is_array($parts)) {
            return false;
        }

        $host = $parts['host'] ?? null;
        if ($host !== null && strcasecmp($host, $request->getHost()) !== 0) {
            return false;
        }

        $path = $parts['path'] ?? '/';
        if (in_array($path, ['/', '/login', '/dashboard'], true)) {
            return false;
        }

        try {
            $routeRequest = Request::create($path.($parts['query'] ?? null ? '?'.$parts['query'] : ''), 'GET');
            $route = app('router')->getRoutes()->match($routeRequest);
        } catch (NotFoundHttpException|ResourceNotFoundException) {
            return false;
        }

        $name = $route->getName();
        if (! is_string($name) || $name === '') {
            return false;
        }

        if (str_starts_with($name, 'platform.')) {
            if (! $user->platformRoles()->where('is_active', true)->exists()) {
                return false;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                if (str_starts_with($middleware, 'platform.permission:')) {
                    $permission = substr($middleware, strlen('platform.permission:'));
                    if (! $this->platformPermissions->allows($user, $permission)) {
                        return false;
                    }
                }
            }

            return true;
        }

        if (! $this->isTenantRoute($route)) {
            return Gate::forUser($user)->allows('manage-erp-settings')
                && in_array($name, ['erp.dashboard', 'company.edit', 'company.save', 'context.branch'], true);
        }

        $availableTenants = $this->tenants->availableFor($user);
        if ($availableTenants->count() === 1) {
            $tenant = $this->tenants->select($user, (int) $availableTenants->first()->id);
        } elseif ($availableTenants->count() > 1) {
            $tenant = $this->tenants->current($user);
        } else {
            $tenant = null;
        }
        if (! $tenant instanceof \App\Models\Tenant) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (str_starts_with($middleware, 'tenant.permission:')) {
                $permission = substr($middleware, strlen('tenant.permission:'));
                if (! $this->tenantPermissions->allows($user, $tenant, $permission)) {
                    return false;
                }
            }

            if (str_starts_with($middleware, 'location.access:')) {
                $parameters = explode(',', substr($middleware, strlen('location.access:')));
                $kind = $parameters[0] ?? null;
                $action = $parameters[1] ?? 'view';
                $permissionAction = match ($action) {
                    'create' => 'create',
                    'update' => 'edit',
                    'delete' => 'delete',
                    default => 'view',
                };
                $permission = $kind === 'warehouse'
                    ? 'warehouses.'.$permissionAction
                    : 'branches.'.$permissionAction;
                if (! $this->tenantPermissions->allows($user, $tenant, $permission)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isTenantRoute(Route $route): bool
    {
        $name = $route->getName();

        return is_string($name)
            && (str_starts_with($name, 'tenant.')
                || str_starts_with($name, 'roles.')
                || str_starts_with($name, 'users.')
                || str_starts_with($name, 'audit-logs.')
                || str_starts_with($name, 'branches.')
                || str_starts_with($name, 'warehouses.')
                || str_starts_with($name, 'context.')
                || str_starts_with($name, 'approvals.'));
    }
}
