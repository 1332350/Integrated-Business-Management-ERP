@extends('layouts.app')

@section('title', 'Company & Branch Dashboard')

@section('content')
@php
    $dashboardSubtitle = ($company?->name ?? 'Company profile not set up').' · '.($activeBranch?->branch_name ?? 'All branches');
@endphp
<x-ui.page-header title="Company & Branch Management" :subtitle="$dashboardSubtitle">
    <x-slot:actions>
        <x-ui.button :href="route('company.edit')">{{ $company ? 'Edit company profile' : 'Set up company' }}</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($company)
    <section class="card shadow-sm mb-4" aria-labelledby="company-summary-title">
        <div class="card-body p-4">
            <div class="row align-items-center g-4">
                <div class="col">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h2 id="company-summary-title" class="h5 mb-0">{{ $company->name }}</h2>
                        <x-ui.status-badge :active="$company->is_active" />
                    </div>
                    <div class="text-body-secondary small mb-3">
                        Company code <span class="font-monospace">{{ $company->company_code }}</span>
                    </div>
                    <dl class="row g-2 mb-0 small">
                        @if ($company->registration_number)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">Registration number</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0">{{ $company->registration_number }}</dd>
                        @endif
                        @if ($company->vat_registration_number)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">VAT number</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0">{{ $company->vat_registration_number }}</dd>
                        @endif
                        @if ($company->email)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">Email</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0"><a href="mailto:{{ $company->email }}">{{ $company->email }}</a></dd>
                        @endif
                        @if ($company->telephone)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">Telephone</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0">{{ $company->telephone }}</dd>
                        @endif
                        @if ($company->website)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">Website</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0"><a href="{{ $company->website }}" target="_blank" rel="noopener noreferrer">{{ $company->website }}</a></dd>
                        @endif
                        <dt class="col-sm-4 col-lg-3 text-body-secondary">Currency</dt>
                        <dd class="col-sm-8 col-lg-9 mb-0">{{ $company->currency_code ?: 'Not set' }}</dd>
                        <dt class="col-sm-4 col-lg-3 text-body-secondary">Tax configuration</dt>
                        <dd class="col-sm-8 col-lg-9 mb-0">
                            {{ $company->tax_enabled ? ($company->tax_name ?: 'Tax').' · '.number_format((float) $company->tax_rate, 2).'%' : 'Disabled' }}
                        </dd>
                        @if ($company->address)
                            <dt class="col-sm-4 col-lg-3 text-body-secondary">Address</dt>
                            <dd class="col-sm-8 col-lg-9 mb-0">{{ $company->address }}</dd>
                        @endif
                    </dl>
                </div>
                @if ($company->logo_path)
                    <div class="col-auto">
                        <img
                            src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->logo_path) }}"
                            alt="{{ $company->name }} logo"
                            class="erp-company-logo"
                        >
                    </div>
                @endif
            </div>
        </div>
    </section>
@else
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-3" role="status">
        <span>Set up your company profile to complete the organization dashboard.</span>
        <x-ui.button :href="route('company.edit')" size="sm">Set up company</x-ui.button>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="text-body-secondary">Total branches</div>
            <div class="display-6 fw-semibold">{{ $totalBranches }}</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="text-body-secondary">Active branches</div>
            <div class="display-6 fw-semibold text-success">{{ $activeBranches }}</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="text-body-secondary">Inactive branches</div>
            <div class="display-6 fw-semibold text-secondary">{{ $inactiveBranches }}</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <div class="text-body-secondary">Total warehouses</div>
            <div class="display-6 fw-semibold">{{ $totalWarehouses }}</div>
        </div></div>
    </div>
</div>

<section class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Branches</h2>
        <x-ui.button :href="route('branches.index')" variant="outline-primary" size="sm">Manage branches</x-ui.button>
    </div>
    <x-ui.table>
            <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Warehouses</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td class="font-monospace">{{ $branch->branch_code }}</td>
                        <td>{{ $branch->branch_name }}</td>
                        <td>{{ \App\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}</td>
                        <td>{{ $branch->warehouses_count }}</td>
                        <td><x-ui.status-badge :active="$branch->is_active" /></td>
                        <td class="text-end"><x-ui.button :href="route('branches.show', $branch)" variant="outline-secondary" size="sm">View</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-body-secondary py-4">No branches have been added.</td></tr>
                @endforelse
            </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$branches" /></x-slot:footer>
    </x-ui.table>
</section>

<section>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Warehouses</h2>
        <x-ui.button :href="route('warehouses.index')" variant="outline-primary" size="sm">Manage warehouses</x-ui.button>
    </div>
    <x-ui.table>
            <thead><tr><th>Code</th><th>Name</th><th>Branch</th><th>Manager</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($warehouses as $warehouse)
                    <tr>
                        <td class="font-monospace">{{ $warehouse->warehouse_code }}</td>
                        <td>{{ $warehouse->warehouse_name }}</td>
                        <td>{{ $warehouse->branch->branch_code }} · {{ $warehouse->branch->branch_name }}</td>
                        <td>{{ $warehouse->warehouse_manager ?: '—' }}</td>
                        <td><x-ui.status-badge :active="$warehouse->is_active" /></td>
                        <td class="text-end"><x-ui.button :href="route('warehouses.show', $warehouse)" variant="outline-secondary" size="sm">View</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-body-secondary py-4">No warehouses have been added.</td></tr>
                @endforelse
            </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$warehouses" /></x-slot:footer>
    </x-ui.table>
</section>
@endsection
