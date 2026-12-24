<nav class="erp-sidebar-nav" aria-label="Main navigation">
    @php
        $navUser = auth()->user();
        $navTenant = app(\App\Services\TenantContextService::class)->current($navUser);
        $navTenantPermissions = $navTenant ? app(\App\Services\PermissionService::class)->effectiveCodes($navUser, $navTenant) : [];
        $navPlatformPermissions = app(\App\Services\PlatformPermissionService::class)->effectiveCodes($navUser);
        $legacyWorkspace = $navUser->is_admin && ! request()->routeIs('tenant.*', 'roles.*', 'users.*', 'approvals.*', 'audit-logs.*', 'platform.*');
    @endphp

    @if ($legacyWorkspace)
        <div class="erp-sidebar-label">Workspace</div>
        <a class="erp-nav-link {{ request()->routeIs('erp.dashboard') ? 'active' : '' }}" href="{{ route('erp.dashboard') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/></svg>
            <span>Dashboard</span>
        </a>
        <div class="erp-sidebar-label mt-4">Organization</div>
        <a class="erp-nav-link {{ request()->routeIs('company.*') ? 'active' : '' }}" href="{{ route('company.edit') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21V5l8-3 8 3v16M8 9h2m4 0h2m-8 4h2m4 0h2m-8 4h2m4 0h2M10 21v-4h4v4"/></svg>
            <span>Company profile</span>
        </a>
        <a class="erp-nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v6m0 0H6v5m6-5h6v5M6 14v3m12-3v3M4 17h4v4H4zm12 0h4v4h-4zM10 9h4v4h-4z"/></svg>
            <span>Branches</span>
        </a>
        <a class="erp-nav-link {{ request()->routeIs('warehouses.*') ? 'active' : '' }}" href="{{ route('warehouses.index') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 9 9-6 9 6v12H3zM3 9h18M8 21v-7h8v7M7 11h2m6 0h2"/></svg>
            <span>Warehouses</span>
        </a>
        @if ($navTenant)
            <div class="erp-sidebar-label mt-4">Tenant administration</div>
            <a class="erp-nav-link" href="{{ route('tenant.dashboard') }}"><span>Open tenant workspace</span></a>
        @elseif (app(\App\Services\TenantContextService::class)->availableFor($navUser)->isNotEmpty())
            <div class="erp-sidebar-label mt-4">Tenant administration</div>
            <a class="erp-nav-link" href="{{ route('tenant.context.index') }}"><span>Select tenant workspace</span></a>
        @endif
    @elseif ($navTenant && ! request()->routeIs('platform.*'))
        <div class="erp-sidebar-label">Tenant workspace</div>
        @if (in_array('dashboard.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('tenant.dashboard') ? 'active' : '' }}" href="{{ route('tenant.dashboard') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/></svg>
                <span>Dashboard</span>
            </a>
        @endif
        @if (in_array('company.profile.view', $navTenantPermissions, true) && in_array('company.profile.edit', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('tenant.company.*') ? 'active' : '' }}" href="{{ route('tenant.company.edit') }}">
                <span>Company profile &amp; settings</span>
            </a>
        @endif
        @if (in_array('branches.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
                <span>Branches</span>
            </a>
        @endif
        @if (in_array('warehouses.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('warehouses.*') ? 'active' : '' }}" href="{{ route('warehouses.index') }}">
                <span>Warehouses</span>
            </a>
        @endif
        @if (in_array('roles.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}" href="{{ route('roles.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6l-8-3zm-3 9 2 2 4-4"/></svg>
                <span>Roles &amp; Permissions</span>
            </a>
        @endif
        @if (in_array('users.view', $navTenantPermissions, true))
            <div class="erp-sidebar-label mt-4">Administration</div>
            <a class="erp-nav-link {{ request()->routeIs('users.dashboard') ? 'active' : '' }}" href="{{ route('users.dashboard') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2m7-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8m7 0a4 4 0 1 0 0-8m5 18v-2a4 4 0 0 0-3-3.87"/></svg>
                <span>User management</span>
            </a>
            <a class="erp-nav-link {{ request()->routeIs('users.index', 'users.show', 'users.edit', 'users.create') ? 'active' : '' }}" href="{{ route('users.index') }}">
                <span>Users</span>
            </a>
            <a class="erp-nav-link {{ request()->routeIs('users.invitations.*') ? 'active' : '' }}" href="{{ route('users.invitations.index') }}">
                <span>Invitations</span>
            </a>
        @endif
        @if (in_array('audit_logs.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('audit-logs.*') ? 'active' : '' }}" href="{{ route('audit-logs.index') }}">
                <span>Audit logs</span>
            </a>
        @endif
        <a class="erp-nav-link {{ request()->routeIs('tenant.context.*') ? 'active' : '' }}" href="{{ route('tenant.context.index') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16M8 6v0m8 6v0m-5 6v0"/></svg>
            <span>Switch workspace</span>
        </a>
    @elseif (in_array('platform.dashboard.view', $navPlatformPermissions, true))
        <div class="erp-sidebar-label">Platform</div>
        <a class="erp-nav-link {{ request()->routeIs('platform.*') ? 'active' : '' }}" href="{{ route('platform.dashboard') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M8 10h.01M16 10h.01"/></svg>
            <span>Platform dashboard</span>
        </a>
        @if (in_array('platform.tenants.view', $navPlatformPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('platform.tenants.*') ? 'active' : '' }}" href="{{ route('platform.tenants.index') }}">
                <span>Customer tenants</span>
            </a>
        @endif
    @endif
</nav>
