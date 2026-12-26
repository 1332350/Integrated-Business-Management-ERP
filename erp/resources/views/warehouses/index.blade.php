@extends('layouts.app')

@section('title', 'Warehouses')

@section('content')
<x-ui.page-header title="Warehouses" subtitle="Manage stock locations and their branch assignments.">
    <x-slot:actions>@if ($canCreate)<x-ui.button :href="route('warehouses.create')">Add warehouse</x-ui.button>@endif</x-slot:actions>
</x-ui.page-header>

<form method="GET" class="card card-body mb-3" data-loading-form>
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="search" class="form-label">Search</label>
            <input id="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Code or name">
        </div>
        <div class="col-md-3">
            <label for="branch_id" class="form-label">Branch</label>
            <select id="branch_id" name="branch_id" class="form-select">
                <option value="">All branches</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($selectedBranchId === (string) $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>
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
            <a class="btn btn-outline-secondary" href="{{ route('warehouses.index') }}">Clear</a>
        </div>
    </div>
</form>

<x-ui.table>
            <thead><tr><th>Code</th><th>Name</th><th>Branch</th><th>Manager</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($warehouses as $warehouse)
                    <tr>
                        <td class="font-monospace">{{ $warehouse->warehouse_code }}</td>
                        <td>{{ $warehouse->warehouse_name }}</td>
                        <td>{{ $warehouse->branch->branch_code }} · {{ $warehouse->branch->branch_name }}</td>
                        <td>{{ $warehouse->warehouse_manager ?: '—' }}</td>
                        <td><x-ui.status-badge :active="$warehouse->is_active" /></td>
                        <td class="text-end text-nowrap">
                            <x-ui.button :href="route('warehouses.show', $warehouse)" variant="outline-secondary" size="sm">View</x-ui.button>
                            @if ($canEdit)
                                <x-ui.button :href="route('warehouses.edit', $warehouse)" variant="outline-primary" size="sm">Edit</x-ui.button>
                                <form method="POST" action="{{ route('warehouses.status', $warehouse) }}" class="d-inline" data-confirm="{{ $warehouse->is_active ? 'Deactivate' : 'Activate' }} this warehouse?">
                                    @csrf
                                    <input type="hidden" name="is_active" value="{{ $warehouse->is_active ? '0' : '1' }}">
                                    <button type="submit" class="btn btn-sm {{ $warehouse->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $warehouse->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            @endif
                            @if ($canDelete)
                                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-warehouse-{{ $warehouse->id }}">Delete</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-body-secondary py-4">No warehouses match the selected filters.</td></tr>
                @endforelse
            </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$warehouses" /></x-slot:footer>
</x-ui.table>

@foreach ($warehouses as $warehouse)
    @if ($canDelete)
    <x-ui.modal id="delete-warehouse-{{ $warehouse->id }}" title="Delete warehouse?">
        <p class="mb-0">Delete <strong>{{ $warehouse->warehouse_name }}</strong> ({{ $warehouse->warehouse_code }})? This action cannot be undone.</p>
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <form method="POST" action="{{ route('warehouses.destroy', $warehouse) }}" data-loading-form>
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" :loading="true">Delete warehouse</x-ui.button>
            </form>
        </x-slot:footer>
    </x-ui.modal>
    @endif
@endforeach
@endsection
