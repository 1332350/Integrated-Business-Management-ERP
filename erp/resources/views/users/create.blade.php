@extends('layouts.app')

@section('title', 'Invite User')

@section('content')
<x-ui.page-header title="Invite user" subtitle="Send a secure, time-limited invitation to join this workspace.">
    <x-slot:actions><x-ui.button :href="route('users.index')" variant="outline-secondary">Back to users</x-ui.button></x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('users.store') }}" data-loading-form>
    @csrf
    <div class="row g-3">
        <div class="col-xl-8">
            <section class="card mb-3">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Personal information</h2></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label for="first_name" class="form-label">First name <span class="text-danger">*</span></label><input id="first_name" name="first_name" value="{{ old('first_name') }}" class="form-control @error('first_name') is-invalid @enderror" required>@error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-6"><label for="last_name" class="form-label">Last name <span class="text-danger">*</span></label><input id="last_name" name="last_name" value="{{ old('last_name') }}" class="form-control @error('last_name') is-invalid @enderror" required>@error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-6"><label for="display_name" class="form-label">Display name</label><input id="display_name" name="display_name" value="{{ old('display_name') }}" class="form-control"></div>
                        <div class="col-md-6"><label for="email" class="form-label">Login email <span class="text-danger">*</span></label><input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autocomplete="email">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-6"><label for="mobile_number" class="form-label">Mobile number</label><input id="mobile_number" name="mobile_number" value="{{ old('mobile_number') }}" class="form-control"></div>
                    </div>
                </div>
            </section>
            <section class="card mb-3">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Company information</h2></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-4"><label for="employee_code" class="form-label">Employee code</label><input id="employee_code" name="employee_code" value="{{ old('employee_code') }}" class="form-control"></div>
                    <div class="col-md-4"><label for="department" class="form-label">Department</label><input id="department" name="department" value="{{ old('department') }}" class="form-control"></div>
                    <div class="col-md-4"><label for="designation" class="form-label">Designation</label><input id="designation" name="designation" value="{{ old('designation') }}" class="form-control"></div>
                    <div class="col-md-6"><label for="account_expires_at" class="form-label">Account expiry</label><input id="account_expires_at" name="account_expires_at" type="date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('account_expires_at') }}" class="form-control"><div class="form-text">Leave blank for no scheduled expiry.</div></div>
                </div></div>
            </section>
            @if ($canManageBranches || $canManageWarehouses)
            <section class="card mb-3">
                <div class="card-header bg-white"><h2 class="h6 mb-0">BRANCH &amp; LOCATION ACCESS</h2></div>
                <div class="card-body">
                    @if ($canManageBranches)
                    <div class="mb-3">
                        <label for="company_id" class="form-label">Company</label>
                        <select id="company_id" name="company_id" class="form-select @error('company_id') is-invalid @enderror">
                            <option value="">Select company</option>
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected((string) old('company_id') === (string) $company->id)>{{ $company->name }} · {{ $company->company_code }}</option>
                            @endforeach
                        </select>
                        @error('company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="table-responsive mb-3">
                        <table class="table align-middle">
                            <thead><tr><th>Branch / shop</th><th>Access level</th></tr></thead>
                            <tbody>
                            @foreach ($branches as $branch)
                                <tr data-company-id="{{ $branch->company_id }}">
                                    <td><strong>{{ $branch->branch_name }}</strong><small class="d-block text-body-secondary">{{ $branch->branch_code }}</small></td>
                                    <td>
                                        <select name="branch_access[{{ $branch->id }}]" class="form-select form-select-sm">
                                            <option value="">No access</option>
                                            <option value="read_only" @selected(old("branch_access.{$branch->id}") === 'read_only')>Read only</option>
                                            <option value="manage" @selected(old("branch_access.{$branch->id}") === 'manage')>Manage</option>
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="default_branch_id" class="form-label">Default Branch</label>
                            <select id="default_branch_id" name="default_branch_id" class="form-select @error('default_branch_id') is-invalid @enderror">
                                <option value="">No default branch</option>
                                @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) old('default_branch_id') === (string) $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>@endforeach
                            </select>
                            @error('default_branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @error('branch_access')<div class="text-danger small">{{ $message }}</div>@enderror
                    @endif
                    @if ($canManageWarehouses)
                    <div class="table-responsive mb-3">
                        <table class="table align-middle">
                            <thead><tr><th>Warehouse</th><th>Branch</th><th>Access level</th></tr></thead>
                            <tbody>
                            @foreach ($warehouses as $warehouse)
                                <tr data-branch-id="{{ $warehouse->branch_id }}">
                                    <td><strong>{{ $warehouse->warehouse_name }}</strong><small class="d-block text-body-secondary">{{ $warehouse->warehouse_code }}</small></td>
                                    <td>{{ $warehouse->branch?->branch_name }}</td>
                                    <td>
                                        <select name="warehouse_access[{{ $warehouse->id }}]" class="form-select form-select-sm">
                                            <option value="">No access</option>
                                            <option value="read_only" @selected(old("warehouse_access.{$warehouse->id}") === 'read_only')>Read only</option>
                                            <option value="manage" @selected(old("warehouse_access.{$warehouse->id}") === 'manage')>Manage</option>
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <label for="default_warehouse_id" class="form-label">Default Warehouse</label>
                        <select id="default_warehouse_id" name="default_warehouse_id" class="form-select @error('default_warehouse_id') is-invalid @enderror">
                            <option value="">No default warehouse</option>
                            @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string) old('default_warehouse_id') === (string) $warehouse->id)>{{ $warehouse->warehouse_code }} · {{ $warehouse->warehouse_name }}</option>@endforeach
                        </select>
                        @error('default_warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @error('warehouse_access')<div class="text-danger small">{{ $message }}</div>@enderror
                    @endif
                </div>
            </section>
            @endif
        </div>
        <div class="col-xl-4">
            <section class="card mb-3">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Assign permissions</h2></div>
                <div class="card-body">
                    <p class="small text-body-secondary">Assign permissions independently for each selected shop. Role assignment is optional.</p>
                    @foreach ($branches as $branch)
                        <details class="border rounded p-2 mb-2" @if(old("branch_access.{$branch->id}")) open @endif>
                            <summary class="fw-semibold">{{ $branch->branch_name }} · {{ $branch->branch_code }}</summary>
                            <div class="mt-2">
                                @foreach ($modules as $module)
                                    <details class="mb-2">
                                        <summary class="small fw-semibold">{{ $module->name }}</summary>
                                        <div class="mt-2">
                                            @foreach ($module->permissions as $permission)
                                                @if (in_array((int) $permission->id, $delegablePermissionIds, true))
                                                    <label class="d-block small mb-1">
                                                        <input type="checkbox"
                                                            name="branch_permissions[{{ $branch->id }}][]"
                                                            value="{{ $permission->id }}"
                                                            @checked(in_array((string) $permission->id, old("branch_permissions.{$branch->id}", []), true))>
                                                        {{ $permission->name }}
                                                    </label>
                                                @endif
                                            @endforeach
                                        </div>
                                    </details>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                    @error('branch_permissions')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                </div>
            </section>
            <div class="alert alert-info small">The invitee will choose their own password through a one-time link. No password is sent or stored in plain text.</div>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2">
            <x-ui.button :href="route('users.index')" variant="outline-secondary">Cancel</x-ui.button>
            <button class="btn btn-primary" type="submit" @disabled($roles->isEmpty())>Send invitation</button>
        </div>
    </div>
</form>
@endsection
