@extends('layouts.app')

@section('title', 'Roles & Permissions')

@section('content')
<x-ui.page-header title="Roles & Permissions" subtitle="Create tenant roles and delegate only the permissions you hold.">
    <x-slot:actions>@if ($canCreate)<x-ui.button :href="route('roles.create')">Create role</x-ui.button>@endif</x-slot:actions>
</x-ui.page-header>

<form method="GET" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="search" class="form-label">Search roles</label>
            <input id="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Role name or code">
        </div>
        <div class="col-md-3">
            <label for="category" class="form-label">Category</label>
            <select id="category" name="category" class="form-select">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">All</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <x-ui.button type="submit" variant="outline-primary" class="flex-grow-1">Filter</x-ui.button>
            <a class="btn btn-outline-secondary" href="{{ route('roles.index') }}">Clear</a>
        </div>
    </div>
</form>

<x-ui.table>
    <thead>
    <tr>
        <th>Role</th><th>Category</th><th>Permissions</th><th>Users</th><th>Status</th><th class="text-end">Actions</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($roles as $role)
        <tr>
            <td>
                <a class="fw-semibold text-decoration-none" href="{{ route('roles.show', $role) }}">{{ $role->name }}</a>
                <div class="small text-body-secondary font-monospace">{{ $role->code }}</div>
                @if ($role->is_system)<span class="badge text-bg-light border">System role</span>@endif
                @if ($role->is_owner_role)<span class="badge text-bg-primary">Protected owner</span>@endif
            </td>
            <td>{{ $role->category ?: '—' }}</td>
            <td>{{ $role->permissions_count }}</td>
            <td>{{ $role->users_count }}</td>
            <td><x-ui.status-badge :active="$role->is_active" /></td>
            <td class="text-end text-nowrap">
                <x-ui.button :href="route('roles.show', $role)" variant="outline-secondary" size="sm">View</x-ui.button>
                @if ($canEdit && ! $role->is_protected && ! $role->is_system)
                    <x-ui.button :href="route('roles.edit', $role)" variant="outline-primary" size="sm">Edit</x-ui.button>
                @endif
                @if ($canAssignPermissions)<x-ui.button :href="route('roles.permissions.edit', $role)" variant="outline-primary" size="sm">Permissions</x-ui.button>@endif
                @if ($canEdit && ! $role->is_protected && ! $role->is_system)
                    <form class="d-inline" method="POST" action="{{ route('roles.status', $role) }}" data-confirm="{{ $role->is_active ? 'Deactivate' : 'Activate' }} this role?">
                        @csrf<input type="hidden" name="is_active" value="{{ $role->is_active ? '0' : '1' }}">
                        <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $role->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-body-secondary py-4">No roles match these filters. Start with a role template or create a custom role.</td></tr>
    @endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$roles" /></x-slot:footer>
</x-ui.table>
@endsection
