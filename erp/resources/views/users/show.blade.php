@extends('layouts.app')

@section('title', 'User Profile')

@section('content')
<x-ui.page-header :title="$target->profile?->display_name ?: $target->name" :subtitle="$target->email">
    <x-slot:actions>
        @if ($canViewActivity)<x-ui.button :href="route('users.login-history', $target)" variant="outline-secondary">Login history</x-ui.button>@endif
        @if ($canViewActivity)<x-ui.button :href="route('users.sessions.index', $target)" variant="outline-secondary">Active sessions</x-ui.button>@endif
        @if ($canViewActivity)<x-ui.button :href="route('users.activity', $target)" variant="outline-secondary">Audit history</x-ui.button>@endif
        @if ($canEdit && $target->tenantMemberships->first()?->status !== 'invited')
            <x-ui.button :href="route('users.edit', $target)" variant="outline-primary">Edit profile</x-ui.button>
        @endif
        @if ($canManageBranches)<x-ui.button :href="route('users.branch-access.edit', $target)" variant="outline-primary">Branch access</x-ui.button>@endif
        @if ($canManageWarehouses)<x-ui.button :href="route('users.warehouse-access.edit', $target)" variant="outline-primary">Warehouse access</x-ui.button>@endif
        @if ($canViewOverrides)<x-ui.button :href="route('users.permission-overrides.edit', $target)" variant="outline-primary">Permission overrides</x-ui.button>@endif
        @if ($canEdit || $canResetPassword || $canManageSecurity)
            <div class="dropdown d-inline-block">
                <button class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Account actions</button>
                <div class="dropdown-menu dropdown-menu-end">
                    @foreach (['active' => [$canActivate, 'Activate'], 'inactive' => [$canDeactivate, 'Deactivate'], 'suspended' => [$canManageSecurity, 'Suspend']] as $status => [$allowed, $label])
                        @if ($allowed && $target->tenantMemberships->first()?->status !== $status)
                            <form method="POST" action="{{ route('users.status', $target) }}" data-confirm="Change this account status to {{ $status }}?">
                                @csrf<input type="hidden" name="status" value="{{ $status }}"><button class="dropdown-item" type="submit">{{ $label }}</button>
                            </form>
                        @endif
                    @endforeach
                    @if ($canManageSecurity)
                        <form method="POST" action="{{ route('users.lock', $target) }}" data-confirm="{{ $target->securitySettings?->is_manually_locked ? 'Unlock' : 'Lock' }} this account?">
                            @csrf<input type="hidden" name="locked" value="{{ $target->securitySettings?->is_manually_locked ? '0' : '1' }}">
                            <button class="dropdown-item" type="submit">{{ $target->securitySettings?->is_manually_locked ? 'Unlock account' : 'Lock account' }}</button>
                        </form>
                    @endif
                    @if ($canResetPassword)
                    <form method="POST" action="{{ route('users.password-reset', $target) }}" data-confirm="Send a password reset link to {{ $target->email }}?">
                        @csrf<button class="dropdown-item" type="submit">Send password reset</button>
                    </form>
                    @endif
                </div>
            </div>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@php($profile = $target->tenantProfiles->first())
@php($membership = $target->tenantMemberships->first())
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-personal" type="button" role="tab">Personal information</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-company" type="button" role="tab">Company information</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-access" type="button" role="tab">Roles &amp; permissions</button></li>
    @if ($canManageBranches)<li class="nav-item"><a class="nav-link" href="{{ route('users.branch-access.edit', $target) }}">Branch access</a></li>@endif
    @if ($canManageWarehouses)<li class="nav-item"><a class="nav-link" href="{{ route('users.warehouse-access.edit', $target) }}">Warehouse access</a></li>@endif
    @if ($canViewOverrides)<li class="nav-item"><a class="nav-link" href="{{ route('users.permission-overrides.edit', $target) }}">Permission overrides</a></li>@endif
    @if ($canViewActivity)<li class="nav-item"><a class="nav-link" href="{{ route('users.login-history', $target) }}">Login history</a></li>@endif
    @if ($canViewActivity)<li class="nav-item"><a class="nav-link" href="{{ route('users.sessions.index', $target) }}">Active sessions</a></li>@endif
    @if ($canViewActivity)<li class="nav-item"><a class="nav-link" href="{{ route('users.activity', $target) }}">Audit history</a></li>@endif
</ul>
<div class="tab-content">
    <section class="tab-pane fade show active" id="tab-personal" role="tabpanel">
        <div class="card"><div class="card-body">
            <div class="row g-3">
                <div class="col-md-6"><div class="small text-body-secondary">Full name</div><strong>{{ $target->profile?->display_name ?: $target->name }}</strong></div>
                <div class="col-md-6"><div class="small text-body-secondary">Email</div><strong>{{ $target->email }}</strong></div>
                <div class="col-md-6"><div class="small text-body-secondary">Mobile number</div><strong>{{ $target->profile?->mobile_number ?: 'Not provided' }}</strong></div>
                <div class="col-md-6"><div class="small text-body-secondary">Account status</div><span class="badge text-bg-{{ $membership?->status === 'active' ? 'success' : ($membership?->status === 'suspended' ? 'danger' : 'secondary') }}">{{ str($membership?->status ?: 'unknown')->title() }}</span></div>
            </div>
        </div></div>
    </section>
    <section class="tab-pane fade" id="tab-company" role="tabpanel">
        <div class="card"><div class="card-body"><div class="row g-3">
            <div class="col-md-4"><div class="small text-body-secondary">Employee code</div><strong>{{ $profile?->employee_code ?: '—' }}</strong></div>
            <div class="col-md-4"><div class="small text-body-secondary">Department</div><strong>{{ $profile?->department ?: '—' }}</strong></div>
            <div class="col-md-4"><div class="small text-body-secondary">Designation</div><strong>{{ $profile?->designation ?: '—' }}</strong></div>
            <div class="col-md-4"><div class="small text-body-secondary">Account expiry</div><strong>{{ $membership?->account_expires_at?->toDateString() ?: 'No expiry' }}</strong></div>
            <div class="col-md-4"><div class="small text-body-secondary">Two-factor authentication</div><strong>{{ $target->profile?->two_factor_enabled ? 'Enabled' : 'Not enabled' }}</strong></div>
        </div></div></div>
    </section>
    <section class="tab-pane fade" id="tab-access" role="tabpanel">
        <div class="row g-3">
            <div class="col-lg-4"><section class="card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Assigned roles</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($target->rolesForTenant($tenant)->orderBy('name')->get() as $assignedRole)
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span>{{ $assignedRole->name }}</span>
                            @if ($canAssignRoles)
                                <form method="POST" action="{{ route('users.roles.remove', [$target, $assignedRole]) }}" data-confirm="Remove the {{ $assignedRole->name }} role from this user?">
                                    @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                                </form>
                            @endif
                        </div>
                    @empty<div class="list-group-item text-body-secondary">No active roles.</div>@endforelse
                </div>
                @if ($canAssignRoles && $availableRoles->isNotEmpty())
                    <div class="card-body border-top">
                        <form method="POST" action="{{ route('users.roles.assign', $target) }}" class="d-flex gap-2">
                            @csrf
                            <label for="role_id" class="visually-hidden">Assign role</label>
                            <select id="role_id" name="role_id" class="form-select form-select-sm" required>
                                <option value="">Select a role</option>
                                @foreach ($availableRoles->whereNotIn('id', $assignedRoleIds) as $availableRole)<option value="{{ $availableRole->id }}">{{ $availableRole->name }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-primary text-nowrap" type="submit">Assign role</button>
                        </form>
                    </div>
                @endif
            </section></div>
            <div class="col-lg-8"><section class="card h-100"><div class="card-header bg-white d-flex justify-content-between"><h2 class="h6 mb-0">Effective permissions</h2><span class="badge text-bg-primary">{{ count($effectivePermissions) }}</span></div>
                <div class="card-body"><div class="d-flex flex-wrap gap-2">@forelse ($effectivePermissions as $permission)<span class="badge text-bg-light border text-dark font-monospace">{{ $permission }}</span>@empty<div class="text-body-secondary">No effective permissions.</div>@endforelse</div></div>
            </section></div>
        </div>
    </section>
</div>
<div class="row g-3 mt-1">
    <div class="col-lg-6"><section class="card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Branch access</h2></div><div class="list-group list-group-flush">
        @if ($accessPolicy?->all_branches)
            <div class="list-group-item">All active branches <span class="badge text-bg-light border">{{ $accessPolicy->all_branches_read_only ? 'Read only' : 'Manage' }}</span></div>
        @else
            @forelse ($branchAccess as $access)<div class="list-group-item d-flex justify-content-between"><span>{{ $access->branch?->branch_name ?: 'Branch unavailable' }}</span><span class="badge text-bg-light border">{{ str($access->access_level)->replace('_', ' ')->title() }}</span></div>@empty<div class="list-group-item text-body-secondary">No branch access assigned.</div>@endforelse
        @endif
        @if ($accessPolicy?->default_branch_id)<div class="list-group-item small text-body-secondary">Default branch ID: {{ $accessPolicy->default_branch_id }}</div>@endif
    </div></section></div>
    <div class="col-lg-6"><section class="card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Warehouse access</h2></div><div class="list-group list-group-flush">
        @if ($accessPolicy?->all_warehouses)
            <div class="list-group-item">All active warehouses <span class="badge text-bg-light border">{{ $accessPolicy->all_warehouses_read_only ? 'Read only' : 'Manage' }}</span></div>
        @else
            @forelse ($warehouseAccess as $access)<div class="list-group-item d-flex justify-content-between"><span>{{ $access->warehouse?->warehouse_name ?: 'Warehouse unavailable' }}</span><span class="badge text-bg-light border">{{ str($access->access_level)->replace('_', ' ')->title() }}</span></div>@empty<div class="list-group-item text-body-secondary">No warehouse access assigned.</div>@endforelse
        @endif
        @if ($accessPolicy?->default_warehouse_id)<div class="list-group-item small text-body-secondary">Default warehouse ID: {{ $accessPolicy->default_warehouse_id }}</div>@endif
    </div></section></div>
    <div class="col-lg-6"><section class="card"><div class="card-header bg-white"><h2 class="h6 mb-0">Recent sign-ins</h2></div><div class="list-group list-group-flush">
        @forelse ($target->loginHistories as $login)<div class="list-group-item d-flex justify-content-between"><span>{{ $login->succeeded ? 'Successful sign-in' : 'Failed sign-in' }} <small class="text-body-secondary">· {{ $login->ip_address ?: 'IP unavailable' }}</small></span><time class="small text-body-secondary">{{ $login->occurred_at->diffForHumans() }}</time></div>@empty<div class="list-group-item text-body-secondary">No sign-in history available.</div>@endforelse
    </div></section></div>
    <div class="col-lg-6"><section class="card"><div class="card-header bg-white"><h2 class="h6 mb-0">Recent audit events</h2></div><div class="list-group list-group-flush">
        @forelse ($activities as $activity)<div class="list-group-item"><strong>{{ str($activity->action)->replace('.', ' ')->title() }}</strong><small class="d-block text-body-secondary">{{ $activity->actor?->name ?? 'System' }} · {{ $activity->occurred_at->diffForHumans() }}</small></div>@empty<div class="list-group-item text-body-secondary">No audit history available.</div>@endforelse
    </div></section></div>
</div>
@endsection
