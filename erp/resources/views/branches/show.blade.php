@extends('layouts.app')

@section('title', $branch->branch_name)

@section('content')
<x-ui.page-header :title="$branch->branch_name" :subtitle="$branch->branch_code">
    <x-slot:actions>
        <x-ui.button :href="route('branches.index')" variant="outline-secondary">Back</x-ui.button>
        <x-ui.button :href="route('branches.edit', $branch)">Edit branch</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4"><span class="text-body-secondary">Type</span><div>{{ \App\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}</div></div>
            <div class="col-md-4"><span class="text-body-secondary">Manager</span><div>{{ $branch->branch_manager ?: '—' }}</div></div>
            <div class="col-md-4"><span class="text-body-secondary">Status</span><div><x-ui.status-badge :active="$branch->is_active" /></div></div>
            <div class="col-md-4"><span class="text-body-secondary">Contact</span><div>{{ $branch->contact_number ?: '—' }}</div></div>
            <div class="col-md-4"><span class="text-body-secondary">Email</span><div>{{ $branch->email ?: '—' }}</div></div>
            <div class="col-md-4"><span class="text-body-secondary">Opening date</span><div>{{ $branch->opening_date?->format('M j, Y') ?? '—' }}</div></div>
            <div class="col-12"><span class="text-body-secondary">Address</span><div>{{ $branch->address ?: '—' }}</div></div>
            <div class="col-md-6"><span class="text-body-secondary">Created by</span><div>{{ $branch->createdBy?->name ?? 'System' }} · {{ $branch->created_at?->format('M j, Y H:i') }}</div></div>
            <div class="col-md-6"><span class="text-body-secondary">Last updated by</span><div>{{ $branch->updatedBy?->name ?? 'System' }} · {{ $branch->updated_at?->format('M j, Y H:i') }}</div></div>
        </div>
    </div>
</div>
<section class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Warehouses</h2>
        <a href="{{ route('warehouses.create', ['branch_id' => $branch->id]) }}" class="btn btn-sm btn-outline-primary">Add warehouse</a>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Code</th><th>Name</th><th>Manager</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($branch->warehouses as $warehouse)
                    <tr>
                        <td class="font-monospace">{{ $warehouse->warehouse_code }}</td>
                        <td>{{ $warehouse->warehouse_name }}</td>
                        <td>{{ $warehouse->warehouse_manager ?: '—' }}</td>
                        <td><span class="badge text-bg-{{ $warehouse->is_active ? 'success' : 'secondary' }}">{{ $warehouse->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-end"><a href="{{ route('warehouses.show', $warehouse) }}" class="btn btn-sm btn-outline-secondary">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-body-secondary py-3">No warehouses assigned.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
