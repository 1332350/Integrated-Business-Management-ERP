@extends('layouts.app')

@section('title', 'Branches')

@section('content')
<x-ui.page-header title="Branches" subtitle="Manage office and retail locations.">
    <x-slot:actions>@if ($canCreate)<x-ui.button :href="route('branches.create')">Add branch</x-ui.button>@endif</x-slot:actions>
</x-ui.page-header>

<form method="GET" class="card card-body mb-3" data-loading-form>
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="search" class="form-label">Search</label>
            <input id="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Code, name, or email">
        </div>
        <div class="col-md-3">
            <label for="type" class="form-label">Branch type</label>
            <select id="type" name="type" class="form-select">
                <option value="">All types</option>
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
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
            <x-ui.button type="submit" variant="outline-primary" class="flex-grow-1" :loading="true">Filter</x-ui.button>
            <a class="btn btn-outline-secondary" href="{{ route('branches.index') }}">Clear</a>
        </div>
    </div>
</form>

<x-ui.table>
            <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Manager</th><th>Warehouses</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td class="font-monospace">{{ $branch->branch_code }}</td>
                        <td>{{ $branch->branch_name }}</td>
                        <td>{{ $types[$branch->branch_type] ?? $branch->branch_type }}</td>
                        <td>{{ $branch->branch_manager ?: '—' }}</td>
                        <td>{{ $branch->warehouses_count }}</td>
                        <td><x-ui.status-badge :active="$branch->is_active" /></td>
                        <td class="text-end text-nowrap">
                            <x-ui.button :href="route('branches.show', $branch)" variant="outline-secondary" size="sm">View</x-ui.button>
                            @if ($canEdit)
                                <x-ui.button :href="route('branches.edit', $branch)" variant="outline-primary" size="sm">Edit</x-ui.button>
                                <form method="POST" action="{{ route('branches.status', $branch) }}" class="d-inline" data-confirm="{{ $branch->is_active ? 'Deactivate' : 'Activate' }} this branch?">
                                    @csrf
                                    <input type="hidden" name="is_active" value="{{ $branch->is_active ? '0' : '1' }}">
                                    <button type="submit" class="btn btn-sm {{ $branch->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $branch->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            @endif
                            @if ($canDelete && $branch->branch_type !== 'head_office' && (int) $branch->warehouses_count === 0)
                                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-branch-{{ $branch->id }}">Delete</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-body-secondary py-4">No branches match the selected filters.</td></tr>
                @endforelse
            </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$branches" /></x-slot:footer>
</x-ui.table>

@foreach ($branches as $branch)
    @if ($canDelete && $branch->branch_type !== 'head_office' && (int) $branch->warehouses_count === 0)
        <x-ui.modal id="delete-branch-{{ $branch->id }}" title="Delete branch?">
            <p class="mb-0">Delete <strong>{{ $branch->branch_name }}</strong> ({{ $branch->branch_code }})? This action cannot be undone.</p>
            <x-slot:footer>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="{{ route('branches.destroy', $branch) }}" data-loading-form>
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="danger" :loading="true">Delete branch</x-ui.button>
                </form>
            </x-slot:footer>
        </x-ui.modal>
    @endif
@endforeach
@endsection
