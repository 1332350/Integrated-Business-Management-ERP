@extends('layouts.app')

@section('title', $role->name)

@section('content')
<x-ui.page-header :title="$role->name" :subtitle="$role->description ?: 'Tenant role details and assigned users.'">
    <x-slot:actions>
        @if ($canAssignPermissions)
            <x-ui.button :href="route('roles.permissions.edit', $role)" variant="outline-primary">Permission matrix</x-ui.button>
        @endif
        @if ($canEdit && ! $role->is_protected && ! $role->is_system)
            <x-ui.button :href="route('roles.edit', $role)" variant="outline-secondary">Edit role</x-ui.button>
            <form method="POST" action="{{ route('roles.status', $role) }}" data-confirm="{{ $role->is_active ? 'Deactivate' : 'Activate' }} this role?">
                @csrf
                <input type="hidden" name="is_active" value="{{ $role->is_active ? '0' : '1' }}">
                <button class="btn btn-outline-secondary" type="submit">{{ $role->is_active ? 'Deactivate role' : 'Activate role' }}</button>
            </form>
        @endif
        @if ($canCreate && ! $role->is_owner_role && ($role->permissions->isEmpty() || $canAssignPermissions))
            <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#duplicate-role">Duplicate role</button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@if ($canCreate && ! $role->is_owner_role && ($role->permissions->isEmpty() || $canAssignPermissions))
    <div class="collapse mb-3" id="duplicate-role">
        <form class="card card-body" method="POST" action="{{ route('roles.duplicate', $role) }}">
            @csrf
            <h2 class="h6">Duplicate role</h2>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="duplicate-name">Name</label><input class="form-control" id="duplicate-name" name="name" value="{{ old('name', $role->name.' Copy') }}" maxlength="120" required></div>
                <div class="col-md-6"><label class="form-label" for="duplicate-code">Code</label><input class="form-control" id="duplicate-code" name="code" value="{{ old('code', $role->code.'-copy') }}" maxlength="120" pattern="[A-Za-z0-9_-]+" required></div>
                <div class="col-md-6"><label class="form-label" for="duplicate-category">Category</label><input class="form-control" id="duplicate-category" name="category" value="{{ old('category', $role->category) }}" maxlength="80"></div>
                <div class="col-md-6"><label class="form-label" for="duplicate-description">Description</label><input class="form-control" id="duplicate-description" name="description" value="{{ old('description', $role->description) }}" maxlength="2000"></div>
                @foreach (['name', 'code', 'category', 'description'] as $field)
                    @error($field)<div class="col-12"><div class="text-danger small">{{ $message }}</div></div>@enderror
                @endforeach
            </div>
            <div class="mt-3"><button class="btn btn-primary" type="submit">Create copy</button></div>
        </form>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="card card-body h-100"><div class="small text-body-secondary">Role code</div><strong class="font-monospace">{{ $role->code }}</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card card-body h-100"><div class="small text-body-secondary">Category</div><strong>{{ $role->category ?: 'Uncategorized' }}</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card card-body h-100"><div class="small text-body-secondary">Direct permissions</div><strong>{{ $role->permissions->count() }}</strong></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card card-body h-100"><div class="small text-body-secondary">Assigned users</div><strong>{{ $role->users->count() }}</strong></div></div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card shadow-sm">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Direct permissions</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($role->permissions->sortBy('code') as $permission)
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <span><strong>{{ $permission->code }}</strong><small class="d-block text-body-secondary">{{ $permission->description }}</small></span>
                        @if ($permission->is_restricted)<span class="badge text-bg-warning align-self-start">Restricted</span>@endif
                    </div>
                @empty
                    <div class="list-group-item text-body-secondary">No direct permissions assigned.</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Assigned users</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($role->users as $user)
                    <div class="list-group-item d-flex justify-content-between">
                        <span>{{ $user->profile?->display_name ?: $user->name }}<small class="d-block text-body-secondary">{{ $user->email }}</small></span>
                        <span class="badge text-bg-light border align-self-center">{{ $user->pivot->tenant_id === $role->tenant_id ? 'Tenant member' : 'Invalid scope' }}</span>
                    </div>
                @empty
                    <div class="list-group-item text-body-secondary">No users are assigned this role.</div>
                @endforelse
            </div>
        </div>
        @if ($canDelete && ! $role->is_protected && ! $role->is_system && ! $role->is_owner_role && $role->users->isEmpty())
            <form class="card card-body mt-3" method="POST" action="{{ route('roles.destroy', $role) }}" data-confirm="Permanently delete this unused role?">
                @csrf
                @method('DELETE')
                <label class="form-label" for="delete-reason">Reason (optional)</label>
                <input class="form-control mb-3" id="delete-reason" name="reason" maxlength="1000">
                <button class="btn btn-outline-danger" type="submit">Delete unused role</button>
            </form>
        @endif
    </div>
</div>
@endsection
