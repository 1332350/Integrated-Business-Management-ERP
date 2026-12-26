@php
    $tenantUi = request()->routeIs('tenant.*', 'roles.*', 'users.*', 'approvals.*', 'audit-logs.*', 'crm.*');
    $platformUi = request()->routeIs('platform.*');
    $platformPermissions = $platformUi && auth()->check()
        ? app(\App\Services\PlatformPermissionService::class)->effectiveCodes(auth()->user())
        : [];
    $layoutHomeRoute = $platformUi
        ? (in_array('platform.dashboard.view', $platformPermissions, true) ? 'platform.dashboard' : 'platform.tenants.index')
        : (request()->routeIs('account.access')
            ? 'account.access'
            : ($tenantUi ? (request()->routeIs('tenant.context.*') ? 'tenant.context.index' : 'tenant.dashboard') : 'dashboard'));
    $breadcrumbs = [['label' => $platformUi ? 'Platform' : ($tenantUi ? 'Workspace' : (request()->routeIs('account.access') ? 'Workspace access' : 'Dashboard')), 'url' => route($layoutHomeRoute)]];

    if (request()->routeIs('login')) {
        $breadcrumbs = [['label' => 'Sign in', 'url' => null]];
    } elseif (request()->routeIs('erp.dashboard', 'tenant.dashboard', 'platform.dashboard')) {
        $breadcrumbs[] = ['label' => 'Overview', 'url' => null];
    } elseif (request()->routeIs('roles.*')) {
        $breadcrumbs[] = ['label' => 'Roles & permissions', 'url' => request()->routeIs('roles.index') ? null : route('roles.index')];
    } elseif (request()->routeIs('tenant.company.*')) {
        $breadcrumbs[] = ['label' => 'Company profile & settings', 'url' => null];
    } elseif (request()->routeIs('users.*')) {
        $breadcrumbs[] = ['label' => 'User management', 'url' => request()->routeIs('users.dashboard') ? null : route('users.dashboard')];
        if (! request()->routeIs('users.dashboard')) {
            $breadcrumbs[] = ['label' => request()->routeIs('users.invitations.*') ? 'Invitations' : (request()->routeIs('users.create') ? 'Invite user' : 'Users'), 'url' => null];
        }
    } elseif (request()->routeIs('company.*')) {
        $breadcrumbs[] = ['label' => 'Company profile', 'url' => null];
    } elseif (request()->routeIs('branches.*')) {
        $breadcrumbs[] = ['label' => 'Branches', 'url' => request()->routeIs('branches.index') ? null : route('branches.index')];
        if (! request()->routeIs('branches.index')) {
            $branch = request()->route('branch');
            $breadcrumbs[] = [
                'label' => $branch instanceof \App\Models\Branch ? $branch->branch_name : (request()->routeIs('branches.create') ? 'New branch' : 'Branch details'),
                'url' => null,
            ];
        }
    } elseif (request()->routeIs('warehouses.*')) {
        $breadcrumbs[] = ['label' => 'Warehouses', 'url' => request()->routeIs('warehouses.index') ? null : route('warehouses.index')];
        if (! request()->routeIs('warehouses.index')) {
            $warehouse = request()->route('warehouse');
            $breadcrumbs[] = [
                'label' => $warehouse instanceof \App\Models\Warehouse ? $warehouse->warehouse_name : (request()->routeIs('warehouses.create') ? 'New warehouse' : 'Warehouse details'),
                'url' => null,
            ];
        }
    } elseif (request()->routeIs('crm.*')) {
        $breadcrumbs[] = ['label' => 'CRM', 'url' => null];
        if (request()->routeIs('crm.customers.*')) {
            $breadcrumbs[] = ['label' => 'Customers', 'url' => request()->routeIs('crm.customers.index') ? null : route('crm.customers.index')];
            if (! request()->routeIs('crm.customers.index')) {
                $customer = request()->route('customer');
                $breadcrumbs[] = [
                    'label' => $customer instanceof \App\Models\Customer ? $customer->name : 'Customer',
                    'url' => null,
                ];
            }
        } elseif (request()->routeIs('crm.categories.*')) {
            $breadcrumbs[] = ['label' => 'Customer categories', 'url' => null];
        } elseif (request()->routeIs('crm.groups.*')) {
            $breadcrumbs[] = ['label' => 'Customer groups', 'url' => null];
        } elseif (request()->routeIs('crm.followups.*')) {
            $breadcrumbs[] = ['label' => 'Follow-ups', 'url' => null];
        } elseif (request()->routeIs('crm.reports.*')) {
            $breadcrumbs[] = ['label' => 'Reports', 'url' => null];
        } elseif (request()->routeIs('crm.statements.*')) {
            $breadcrumbs[] = ['label' => 'Customer Statements', 'url' => null];
        } elseif (request()->routeIs('crm.credit.*')) {
            $breadcrumbs[] = ['label' => 'Credit Management', 'url' => null];
        }
    }
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ERP Workspace') · Integrated Business Management ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="erp-body">
    <div class="erp-shell">
        @auth
            <aside class="erp-sidebar d-none d-lg-flex">
                <a class="erp-brand" href="{{ route($layoutHomeRoute) }}">
                    <span class="erp-brand-mark">E</span>
                    <span><strong>Integrated Business Management ERP</strong><small>Management workspace</small></span>
                </a>
                @include('layouts._sidebar-nav')
                <div class="erp-sidebar-footer">
                    <div class="small text-white-50">Signed in as</div>
                    <div class="text-white text-truncate">{{ auth()->user()->name }}</div>
                    <div class="small text-white-50">Administrator</div>
                </div>
            </aside>
        @endauth

        <div class="erp-main">
            @auth
            <header class="erp-topbar">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    @auth
                        <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#erpMobileNav" aria-controls="erpMobileNav" aria-label="Open navigation">
                            <span aria-hidden="true">☰</span>
                        </button>
                        <a class="erp-mobile-brand d-lg-none" href="{{ route($layoutHomeRoute) }}">Integrated Business Management ERP</a>
                        @if ($tenantUi)
                            <a class="erp-company-context" href="{{ route('tenant.context.index') }}">
                                <span class="erp-context-caption">Workspace</span>
                                <strong>{{ $layoutTenant?->name ?? 'Select workspace' }}</strong>
                            </a>
                        @elseif ($platformUi)
                            <a class="erp-company-context" href="{{ route($layoutHomeRoute) }}">
                                <span class="erp-context-caption">Platform</span>
                                <strong>Administration</strong>
                            </a>
                        @elseif ($tenantUi)
                            @if ($layoutTenant)
                                <form method="POST" action="{{ route('context.branch') }}" class="erp-branch-context d-none d-sm-flex" data-auto-submit>
                                    @csrf
                                    <label for="active_branch_id" class="erp-context-caption">Branch / shop</label>
                                    <select id="active_branch_id" name="branch_id" class="form-select form-select-sm" aria-label="Select active branch">
                                        <option value="">All authorized branches</option>
                                        @foreach ($layoutBranches as $branch)
                                            <option value="{{ $branch->id }}" @selected($activeBranch?->id === $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @endif
                        @elseif (auth()->user()->is_admin)
                            <a class="erp-company-context" href="{{ route('company.edit') }}">
                                <span class="erp-context-caption">Company</span>
                                <strong>{{ $layoutCompany?->name ?? 'Set up company' }}</strong>
                                @if ($layoutCompany)<small>{{ $layoutCompany->company_code }}</small>@endif
                            </a>
                            <form method="POST" action="{{ route('context.branch') }}" class="erp-branch-context d-none d-sm-flex" data-auto-submit>
                                @csrf
                                <label for="active_branch_id" class="erp-context-caption">Branch</label>
                                <select id="active_branch_id" name="branch_id" class="form-select form-select-sm" aria-label="Select active branch">
                                    <option value="">All branches</option>
                                    @foreach ($layoutBranches as $branch)
                                        <option value="{{ $branch->id }}" @selected($activeBranch?->id === $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @endif
                    @else
                        <a class="erp-mobile-brand" href="{{ route('login') }}">Integrated Business Management ERP</a>
                    @endauth
                </div>

                @auth
                    <div class="d-flex align-items-center gap-2">
                        <div class="dropdown" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                            <button class="btn btn-light erp-icon-button position-relative" type="button" aria-label="Notifications" x-bind:aria-expanded="open.toString()" x-on:click="open = ! open">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/></svg>
                                @if (session()->has('status') || session()->has('error'))
                                    <span class="erp-notification-dot"></span>
                                @endif
                            </button>
                            <div class="dropdown-menu dropdown-menu-end erp-notification-menu" x-cloak x-show="open" x-on:click.outside="open = false">
                                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                    <strong>Notifications</strong><span class="small text-body-secondary">Recent</span>
                                </div>
                                @if (session('status'))
                                    <div class="px-3 py-3 small"><span class="text-success fw-semibold">Completed</span><div>{{ session('status') }}</div></div>
                                @elseif (session('error'))
                                    <div class="px-3 py-3 small"><span class="text-danger fw-semibold">Needs attention</span><div>{{ session('error') }}</div></div>
                                @else
                                    <div class="px-3 py-4 text-center small text-body-secondary">You’re all caught up.</div>
                                @endif
                            </div>
                        </div>
                        <div class="dropdown">
                            <button class="btn btn-light erp-user-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="erp-avatar">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                                <span class="d-none d-md-inline text-start"><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end shadow-sm">
                                <div class="px-3 py-2">
                                    <div class="fw-semibold">{{ auth()->user()->name }}</div>
                                    <div class="small text-body-secondary">{{ auth()->user()->email }}</div>
                                </div>
                                <div class="dropdown-divider"></div>
                                @if ($tenantUi && $layoutTenant && app(\App\Services\PermissionService::class)->allows(auth()->user(), $layoutTenant, 'company.profile.edit'))
                                    <a class="dropdown-item" href="{{ route('tenant.company.edit') }}">Company settings</a>
                                @elseif (! $tenantUi && ! $platformUi)
                                    <a class="dropdown-item" href="{{ route('company.edit') }}">Company settings</a>
                                @endif
                                <a class="dropdown-item" href="{{ route('password.change') }}">Change password</a>
                                <form method="POST" action="{{ route('logout-all') }}" data-confirm="Sign out of every device and session?">
                                    @csrf
                                    <button class="dropdown-item text-danger" type="submit">Logout all devices</button>
                                </form>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button class="dropdown-item text-danger" type="submit">Sign out</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @else
                    <a class="btn btn-primary btn-sm" href="{{ route('login') }}">Administrator sign in</a>
                @endauth
            </header>
            @endauth

            <main class="erp-content">
                @unless (request()->routeIs('login'))
                    <nav aria-label="Breadcrumb">
                        <ol class="breadcrumb erp-breadcrumb">
                            @foreach ($breadcrumbs as $breadcrumb)
                                <li class="breadcrumb-item {{ $loop->last ? 'active' : '' }}" @if ($loop->last) aria-current="page" @endif>
                                    @if ($breadcrumb['url'] && ! $loop->last)
                                        <a href="{{ $breadcrumb['url'] }}">{{ $breadcrumb['label'] }}</a>
                                    @else
                                        {{ $breadcrumb['label'] }}
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                @endunless

                @if (session('status'))
                    <x-ui.alert type="success" :message="session('status')" />
                @endif
                @if (session('error'))
                    <x-ui.alert type="danger" :message="session('error')" />
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <p class="fw-semibold mb-1">Please review the highlighted fields.</p>
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @yield('content')
            </main>

            <footer class="erp-footer">
                <span>Integrated Business Management ERP</span>
                <span>Company &amp; Branch Management</span>
            </footer>
        </div>
    </div>

    @auth
        <div class="offcanvas offcanvas-start erp-mobile-sidebar" tabindex="-1" id="erpMobileNav" aria-labelledby="erpMobileNavTitle">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title h5" id="erpMobileNavTitle">Integrated Business Management ERP</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close navigation"></button>
            </div>
            <div class="offcanvas-body p-0">
                @if (auth()->user()->is_admin && ! $tenantUi && ! $platformUi)
                    <form method="POST" action="{{ route('context.branch') }}" class="p-3 border-bottom border-secondary-subtle" data-auto-submit>
                        @csrf
                        <label for="active_branch_id_mobile" class="form-label small text-white-50 mb-1">Active branch</label>
                        <select id="active_branch_id_mobile" name="branch_id" class="form-select form-select-sm" aria-label="Select active branch">
                            <option value="">All branches</option>
                            @foreach ($layoutBranches as $branch)
                                <option value="{{ $branch->id }}" @selected($activeBranch?->id === $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
                @include('layouts._sidebar-nav')
            </div>
        </div>
    @endauth
</body>
</html>
