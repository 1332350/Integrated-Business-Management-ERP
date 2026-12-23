@extends('layouts.app')

@section('title', $warehouse->warehouse_name)

@section('content')
<x-ui.page-header :title="$warehouse->warehouse_name" :subtitle="$warehouse->warehouse_code">
    <x-slot:actions>
        <x-ui.button :href="route('warehouses.index')" variant="outline-secondary">Back</x-ui.button>
        <x-ui.button :href="route('warehouses.edit', $warehouse)">Edit warehouse</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>
<div class="card shadow-sm">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6"><span class="text-body-secondary">Branch</span><div><a href="{{ route('branches.show', $warehouse->branch) }}">{{ $warehouse->branch->branch_code }} · {{ $warehouse->branch->branch_name }}</a></div></div>
            <div class="col-md-6"><span class="text-body-secondary">Manager</span><div>{{ $warehouse->warehouse_manager ?: '—' }}</div></div>
            <div class="col-md-6"><span class="text-body-secondary">Status</span><div><x-ui.status-badge :active="$warehouse->is_active" /></div></div>
            <div class="col-12"><span class="text-body-secondary">Address</span><div>{{ $warehouse->address ?: '—' }}</div></div>
            <div class="col-md-6"><span class="text-body-secondary">Created</span><div>{{ $warehouse->created_at?->format('M j, Y H:i') }}</div></div>
            <div class="col-md-6"><span class="text-body-secondary">Updated</span><div>{{ $warehouse->updated_at?->format('M j, Y H:i') }}</div></div>
        </div>
    </div>
</div>
@endsection
