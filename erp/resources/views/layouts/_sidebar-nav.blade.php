<nav class="erp-sidebar-nav" aria-label="Main navigation">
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
</nav>
