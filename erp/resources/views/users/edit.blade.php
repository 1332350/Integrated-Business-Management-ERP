@extends('layouts.app')

@section('title', 'Edit User')

@section('content')
<x-ui.page-header title="Edit user" subtitle="Update workspace-specific employment details and account expiry.">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>

@php($profile = $target->tenantProfiles->first())
@php($membership = $target->tenantMemberships->first())
<form method="POST" action="{{ route('users.update', $target) }}" data-loading-form>
    @csrf
    @method('PUT')
    <div class="row g-3">
        <div class="col-xl-8">
            <section class="card">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Workspace profile</h2></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" value="{{ $target->profile?->display_name ?: $target->name }}" disabled></div>
                        <div class="col-md-6"><label class="form-label">Login email</label><input class="form-control" value="{{ $target->email }}" disabled></div>
                        <div class="col-md-4"><label for="employee_code" class="form-label">Employee code</label><input id="employee_code" name="employee_code" value="{{ old('employee_code', $profile?->employee_code) }}" class="form-control"></div>
                        <div class="col-md-4"><label for="department" class="form-label">Department</label><input id="department" name="department" value="{{ old('department', $profile?->department) }}" class="form-control"></div>
                        <div class="col-md-4"><label for="designation" class="form-label">Designation</label><input id="designation" name="designation" value="{{ old('designation', $profile?->designation) }}" class="form-control"></div>
                        <div class="col-md-6"><label for="account_expires_at" class="form-label">Account expiry</label><input id="account_expires_at" name="account_expires_at" type="date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('account_expires_at', $membership?->account_expires_at?->toDateString()) }}" class="form-control"><div class="form-text">Clear to remove a previously scheduled expiry.</div></div>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="card">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Account status</h2></div>
                <div class="card-body">
                    <span class="badge text-bg-secondary">{{ str($membership?->status)->title() }}</span>
                    <p class="small text-body-secondary mt-2 mb-0">Use the profile actions to activate, deactivate or suspend the account. Company-wide identity details are not editable here.</p>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="card h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0">Branch &amp; location access</h2>
                    @if ($canManageBranches)<a class="btn btn-sm btn-outline-primary" href="{{ route('users.branch-access.edit', $target) }}">Manage</a>@endif
                </div>
                <div class="card-body">
                    @if ($accessPolicy?->all_branches)
                        <strong>All active branches</strong>
                        <small class="d-block text-body-secondary">{{ $accessPolicy->all_branches_read_only ? 'Read only' : 'Manage' }}</small>
                    @else
                        @forelse ($branchAccess as $access)
                            <div class="d-flex justify-content-between gap-2 mb-2">
                                <span>{{ $access->branch?->branch_name ?: 'Branch unavailable' }}</span>
                                <span class="small text-body-secondary">{{ str($access->access_level)->replace('_',' ')->title() }}</span>
                            </div>
                        @empty
                            <div class="text-body-secondary">No branch access assigned.</div>
                        @endforelse
                    @endif
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="card h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0">Warehouse access</h2>
                    @if ($canManageWarehouses)<a class="btn btn-sm btn-outline-primary" href="{{ route('users.warehouse-access.edit', $target) }}">Manage</a>@endif
                </div>
                <div class="card-body">
                    @if ($accessPolicy?->all_warehouses)
                        <strong>All active warehouses</strong>
                        <small class="d-block text-body-secondary">{{ $accessPolicy->all_warehouses_read_only ? 'Read only' : 'Manage' }}</small>
                    @else
                        @forelse ($warehouseAccess as $access)
                            <div class="d-flex justify-content-between gap-2 mb-2">
                                <span>{{ $access->warehouse?->warehouse_name ?: 'Warehouse unavailable' }}</span>
                                <span class="small text-body-secondary">{{ str($access->access_level)->replace('_',' ')->title() }}</span>
                            </div>
                        @empty
                            <div class="text-body-secondary">No warehouse access assigned.</div>
                        @endforelse
                    @endif
                </div>
            </section>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2">
            <x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Cancel</x-ui.button>
            <button class="btn btn-primary" type="submit">Save changes</button>
        </div>
    </div>
</form>
@endsection
