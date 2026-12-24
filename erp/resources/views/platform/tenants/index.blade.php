@extends('layouts.app')

@section('title', 'Customer tenants')

@section('content')
<x-ui.page-header title="Customer tenants" subtitle="Create and manage customer workspaces independently of tenant-level roles.">
    @if (auth()->user()->platformRoles()->where('platform_roles.code', 'platform-super-admin')->where('platform_roles.is_active', true)->exists())
        <x-slot:actions>
            <a class="btn btn-primary" href="{{ route('platform.tenants.create') }}">Create tenant</a>
        </x-slot:actions>
    @endif
</x-ui.page-header>

<div class="card erp-card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('platform.tenants.index') }}" class="row g-2 align-items-end">
            <div class="col-md-7">
                <label for="search" class="form-label">Search tenants</label>
                <input id="search" name="search" value="{{ request('search') }}" class="form-control" maxlength="120" placeholder="Tenant name or code">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="suspended" @selected(request('status') === 'suspended')>Suspended</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary" type="submit">Filter</button>
                <a class="btn btn-outline-secondary" href="{{ route('platform.tenants.index') }}">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card erp-card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Tenant</th><th>Code</th><th>Company profiles</th><th>Status</th><th>Created</th><th></th></tr></thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    <tr>
                        <td class="fw-semibold">{{ $tenant->name }}</td>
                        <td><code>{{ $tenant->slug }}</code></td>
                        <td>{{ $tenant->companies_count }}</td>
                        <td><x-ui.status-badge :active="$tenant->status === 'active'" :active-label="'Active'" :inactive-label="'Suspended'" /></td>
                        <td>{{ $tenant->created_at?->format('M j, Y') }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.tenants.show', $tenant) }}">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-body-secondary py-5">No customer tenants have been created.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $tenants->links() }}</div>
</div>
@endsection
