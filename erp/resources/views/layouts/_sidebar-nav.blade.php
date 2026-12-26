<nav class="erp-sidebar-nav" aria-label="Main navigation">
    @php
        $navUser = auth()->user();
        $navTenant = app(\App\Services\TenantContextService::class)->current($navUser);
        $navTenantPermissions = $navTenant ? app(\App\Services\PermissionService::class)->effectiveCodes($navUser, $navTenant) : [];
        $navPlatformPermissions = app(\App\Services\PlatformPermissionService::class)->effectiveCodes($navUser);
        $legacyWorkspace = $navUser->is_admin && ! request()->routeIs('tenant.*', 'roles.*', 'users.*', 'approvals.*', 'audit-logs.*', 'crm.*', 'platform.*');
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
        @if (in_array('system_settings.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('system-settings.*') ? 'active' : '' }}" href="{{ route('system-settings.index') }}">
                <span>System configuration</span>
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
        @php
            $crmAccess = collect([
                'crm.dashboard.view',
                'crm.customers.view',
                'crm.followups.view',
                'crm.reports.view',
                'crm.statements.view',
                'crm.credit.view',
                'crm.categories.manage',
                'crm.groups.manage',
            ])->contains(fn (string $permission) => in_array($permission, $navTenantPermissions, true));
        @endphp
        @if ($crmAccess)
            <div class="erp-sidebar-label mt-4">SALES &amp; CRM</div>
        @endif
        @if (in_array('crm.dashboard.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.dashboard') ? 'active' : '' }}" href="{{ route('crm.dashboard') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="4" rx="1"/><rect x="14" y="11" width="7" height="10" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                <span>CRM Dashboard</span>
            </a>
        @endif
        @if (in_array('crm.customers.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.customers.*') ? 'active' : '' }}" href="{{ route('crm.customers.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8m8-2h5m-2.5-2.5v5"/></svg>
                <span>Customers</span>
            </a>
        @endif
        @if (in_array('crm.categories.manage', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.categories.*') ? 'active' : '' }}" href="{{ route('crm.categories.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13 13 20l-9-9V4h7l9 9zM8 8h.01"/></svg>
                <span>Customer Categories</span>
            </a>
        @endif
        @if (in_array('crm.groups.manage', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.groups.*') ? 'active' : '' }}" href="{{ route('crm.groups.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M8.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8m8-1a3 3 0 1 0 0-6m2 7a4 4 0 0 1 4 4v2"/></svg>
                <span>Customer Groups</span>
            </a>
        @endif
        @if (in_array('crm.followups.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.followups.*') ? 'active' : '' }}" href="{{ route('crm.followups.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h3m-3 4h6"/></svg>
                <span>Follow-ups</span>
            </a>
        @endif
        @if (in_array('crm.statements.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.statements.*') ? 'active' : '' }}" href="{{ route('crm.statements.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h9l5 5v15H6zM15 2v6h5M9 13h8m-8 4h8"/></svg>
                <span>Customer Statements</span>
            </a>
        @endif
        @if (in_array('crm.credit.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.credit.*') ? 'active' : '' }}" href="{{ route('crm.credit.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>
                <span>Credit Management</span>
            </a>
        @endif
        @if (in_array('crm.reports.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('crm.reports.*') ? 'active' : '' }}" href="{{ route('crm.reports.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10m6 10V4m6 16v-7m4 7H2"/></svg>
                <span>CRM Reports</span>
            </a>
        @endif
        @if (collect(['quotations.view','sales.quotations.view'])->contains(fn ($permission) => in_array($permission, $navTenantPermissions, true)))
            <div class="erp-sidebar-label mt-4">SALES</div>
            <a class="erp-nav-link {{ request()->routeIs('quotations.*') ? 'active' : '' }}" href="{{ route('quotations.dashboard') }}">
                <span>Quotations</span>
            </a>
            @if (in_array('quotations.approve', $navTenantPermissions, true))
                <a class="erp-nav-link {{ request()->routeIs('quotations.approvals.*') ? 'active' : '' }}" href="{{ route('quotations.approvals.pending') }}">
                    <span>Pending approvals</span>
                </a>
            @endif
        @endif
        @if (in_array('sales_orders.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('sales-orders.*') ? 'active' : '' }}" href="{{ route('sales-orders.dashboard') }}">
                <span>Sales Orders</span>
            </a>
            @if (in_array('sales_orders.approve', $navTenantPermissions, true))
                <a class="erp-nav-link {{ request()->routeIs('sales-orders.approvals.*') ? 'active' : '' }}" href="{{ route('sales-orders.approvals.pending') }}">
                    <span>Order approval queue</span>
                </a>
            @endif
        @endif
        @if (in_array('invoices.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('invoices.*') ? 'active' : '' }}" href="{{ route('invoices.dashboard') }}">
                <span>Tax Invoices</span>
            </a>
            @if (in_array('invoices.approve', $navTenantPermissions, true))
                <a class="erp-nav-link {{ request()->routeIs('invoices.approvals.*') ? 'active' : '' }}" href="{{ route('invoices.approvals.pending') }}">
                    <span>Invoice approval queue</span>
                </a>
            @endif
        @endif
        @if (in_array('payments.view', $navTenantPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('payments.*') ? 'active' : '' }}" href="{{ route('payments.index') }}">
                <span>Payments</span>
            </a>
        @endif
        @if (in_array('pos.view', $navTenantPermissions, true))
            <div class="erp-sidebar-label mt-4">POINT OF SALE</div>
            <a class="erp-nav-link {{ request()->routeIs('pos.dashboard') ? 'active' : '' }}" href="{{ route('pos.dashboard') }}"><span>POS Dashboard</span></a>
            <a class="erp-nav-link {{ request()->routeIs('pos.speed') ? 'active' : '' }}" href="{{ route('pos.speed') }}"><span>Speed POS</span></a>
            <a class="erp-nav-link {{ request()->routeIs('pos.standard') ? 'active' : '' }}" href="{{ route('pos.standard') }}"><span>Standard POS</span></a>
            @if (in_array('pos.manage_terminals', $navTenantPermissions, true))
                <a class="erp-nav-link {{ request()->routeIs('pos.terminals') ? 'active' : '' }}" href="{{ route('pos.terminals') }}"><span>Terminals</span></a>
            @endif
            <a class="erp-nav-link {{ request()->routeIs('pos.open','pos.session.*') ? 'active' : '' }}" href="{{ route('pos.open') }}"><span>Open/Close Session</span></a>
            <a class="erp-nav-link {{ request()->routeIs('pos.held.*') ? 'active' : '' }}" href="{{ route('pos.held') }}"><span>Held Sales</span></a>
            @if (in_array('pos.view_reports', $navTenantPermissions, true))
                <a class="erp-nav-link {{ request()->routeIs('pos.reports') ? 'active' : '' }}" href="{{ route('pos.reports') }}"><span>POS Reports</span></a>
            @endif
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
    @elseif (in_array('platform.dashboard.view', $navPlatformPermissions, true) || in_array('platform.tenants.view', $navPlatformPermissions, true))
        <div class="erp-sidebar-label">Platform</div>
        @if (in_array('platform.dashboard.view', $navPlatformPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('platform.dashboard') ? 'active' : '' }}" href="{{ route('platform.dashboard') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M8 10h.01M16 10h.01"/></svg>
                <span>Platform dashboard</span>
            </a>
        @endif
        @if (in_array('platform.tenants.view', $navPlatformPermissions, true))
            <a class="erp-nav-link {{ request()->routeIs('platform.tenants.*') ? 'active' : '' }}" href="{{ route('platform.tenants.index') }}">
                <span>Customer tenants</span>
            </a>
        @endif
    @endif
</nav>
