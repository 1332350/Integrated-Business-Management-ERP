@extends('layouts.app')

@section('title', 'Warehouse Access')

@section('content')
<x-ui.page-header title="Warehouse access" :subtitle="'Configure authorized warehouses for '.$target->name">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('users.warehouse-access.update', $target) }}" data-loading-form>
    @csrf
    @method('PUT')
    <section class="card mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Access scope</h2></div>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="all_warehouses" name="all_warehouses" value="1" @checked(old('all_warehouses', $policy?->all_warehouses))>
                <label class="form-check-label fw-semibold" for="all_warehouses">All active warehouses in this workspace</label>
            </div>
            <div class="form-check ms-4">
                <input class="form-check-input" type="checkbox" id="all_warehouses_read_only" name="all_warehouses_read_only" value="1" @checked(old('all_warehouses_read_only', $policy?->all_warehouses_read_only ?? true))>
                <label class="form-check-label" for="all_warehouses_read_only">Read-only access when all warehouses are selected</label>
            </div>
            <div class="col-md-6 mt-3">
                <label for="default_warehouse_id" class="form-label">Default warehouse</label>
                <select id="default_warehouse_id" name="default_warehouse_id" class="form-select">
                    <option value="">No default warehouse</option>
                    @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string) old('default_warehouse_id', $policy?->default_warehouse_id) === (string) $warehouse->id)>{{ $warehouse->warehouse_code }} · {{ $warehouse->warehouse_name }}</option>@endforeach
                </select>
            </div>
            @error('warehouse_access')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            @error('default_warehouse_id')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        </div>
    </section>

    <section class="card mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Selected warehouses</h2></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Warehouse</th><th>Branch</th><th>Access level</th></tr></thead>
                <tbody>
                @forelse ($warehouses as $warehouse)
                    <tr>
                        <td><strong>{{ $warehouse->warehouse_name }}</strong><small class="d-block text-body-secondary">{{ $warehouse->warehouse_code }}</small></td>
                        <td>{{ $warehouse->branch?->branch_name }}</td>
                        <td><label class="visually-hidden" for="warehouse-access-{{ $warehouse->id }}">Access for {{ $warehouse->warehouse_name }}</label>
                            <select id="warehouse-access-{{ $warehouse->id }}" name="warehouse_access[{{ $warehouse->id }}]" class="form-select form-select-sm">
                                <option value="">No access</option>
                                <option value="read_only" @selected(old("warehouse_access.{$warehouse->id}", $selectedAccess[$warehouse->id] ?? '') === 'read_only')>Read only</option>
                                <option value="manage" @selected(old("warehouse_access.{$warehouse->id}", $selectedAccess[$warehouse->id] ?? '') === 'manage')>Manage</option>
                            </select>
                        </td>
                    </tr>
                @empty<tr><td colspan="3" class="text-center text-body-secondary py-4">No active warehouses are assigned to this workspace.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="row g-3">
        <div class="col-md-8"><label for="reason" class="form-label">Reason for change</label><textarea id="reason" name="reason" rows="2" class="form-control" maxlength="1000">{{ old('reason') }}</textarea></div>
        <div class="col-md-4 d-flex align-items-end justify-content-end gap-2"><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Cancel</x-ui.button><button class="btn btn-primary" type="submit">Save warehouse access</button></div>
    </div>
</form>
@endsection
