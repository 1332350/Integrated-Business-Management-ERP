@extends('layouts.app')

@section('title', 'Workspace Dashboard')

@section('content')
<x-ui.page-header :title="$tenant->name" subtitle="Tenant workspace overview.">
    <x-slot:actions>
        @if ($canEditCompany)
            <x-ui.button :href="route('tenant.company.edit')" variant="primary">Company settings</x-ui.button>
        @endif
        <x-ui.button :href="route('tenant.context.index')" variant="outline-secondary">Switch workspace</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Company profiles</span><strong class="fs-4">{{ $companyCount }}</strong></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Branches</span><strong class="fs-4">{{ $branchCount }}</strong><span class="small text-success">{{ $activeBranchCount }} active</span></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Warehouses</span><strong class="fs-4">{{ $warehouseCount }}</strong></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Tenant users</span><strong class="fs-4">{{ $activeUserCount }}</strong><span class="small text-body-secondary">{{ $pendingInvitationCount }} pending</span></div></div>
</div>

<div class="row g-3 mb-4">
    @if ($canEditCompany)
        <div class="col-sm-6 col-xl-4"><a class="card card-body h-100 text-decoration-none" href="{{ route('tenant.company.edit') }}"><strong>Company Profile &amp; Settings</strong><span class="small text-body-secondary">Business details, address, contact, logo and tax defaults</span></a></div>
    @endif
    @if ($canManageBranches)
        <div class="col-sm-6 col-xl-4"><a class="card card-body h-100 text-decoration-none" href="{{ route('branches.index') }}"><strong>Branch Management</strong><span class="small text-body-secondary">Manage tenant-authorized branches</span></a></div>
    @endif
    @if ($canManageWarehouses)
        <div class="col-sm-6 col-xl-4"><a class="card card-body h-100 text-decoration-none" href="{{ route('warehouses.index') }}"><strong>Warehouse Management</strong><span class="small text-body-secondary">Manage tenant-authorized warehouses</span></a></div>
    @endif
    @if ($canManageUsers)
        <div class="col-sm-6 col-xl-4"><a class="card card-body h-100 text-decoration-none" href="{{ route('users.dashboard') }}"><strong>User Management</strong><span class="small text-body-secondary">Invite users and manage memberships</span></a></div>
    @endif
    @if ($canManageRoles)
        <div class="col-sm-6 col-xl-4"><a class="card card-body h-100 text-decoration-none" href="{{ route('roles.index') }}"><strong>Roles &amp; Permissions</strong><span class="small text-body-secondary">Manage custom tenant roles and access</span></a></div>
    @endif
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Company profiles in this tenant</h2></div>
    <div class="list-group list-group-flush">
        @forelse ($companies as $company)
            <div class="list-group-item d-flex justify-content-between align-items-center gap-3">
                <span>{{ $company->name }}<small class="d-block text-body-secondary">{{ $company->company_code }}</small></span>
                <x-ui.status-badge :active="$company->is_active" />
            </div>
        @empty
            <div class="list-group-item text-body-secondary">No company profiles have been assigned to this tenant yet.</div>
        @endforelse
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="small text-body-secondary">Head Office Profile</div>
            @if ($headOffice)
                <h2 class="h6 mt-1">{{ $headOffice->branch_name }}</h2>
                <div>{{ $headOffice->branch_code }}</div>
                <div class="small text-body-secondary">{{ $headOffice->address ?: 'Address not provided' }}</div>
            @else
                <p class="text-body-secondary mb-0">Head Office has not been configured yet. Contact your platform administrator.</p>
            @endif
        </div></div>
    </div>
    <div class="col-md-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="small text-body-secondary">Authorized location context</div>
            <h2 class="h6 mt-1">{{ $activeBranch?->branch_name ?? 'All authorized branches' }}</h2>
            <div class="small text-body-secondary">{{ $activeWarehouse?->warehouse_name ?? 'All authorized warehouses' }}</div>
        </div></div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Recent tenant activity</h2></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Activity</th><th>Actor</th><th>Module</th><th>Date</th></tr></thead>
            <tbody>
                @forelse ($recentActivities as $activity)
                    <tr>
                        <td>{{ str($activity->action)->replace('.', ' ')->headline() }}</td>
                        <td>{{ $activity->actor?->name ?? 'System' }}</td>
                        <td>{{ str($activity->module)->replace('_', ' ')->headline() }}</td>
                        <td>{{ $activity->occurred_at->format('M j, Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-body-secondary py-4">No tenant activities recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
