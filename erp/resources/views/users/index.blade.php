@extends('layouts.app')

@section('title', 'Users')

@section('content')
<x-ui.page-header title="Users" subtitle="Search and manage users belonging to this workspace.">
    <x-slot:actions>
        <x-ui.button :href="route('users.dashboard')" variant="outline-secondary">Dashboard</x-ui.button>
        <x-ui.button :href="route('users.invitations.index')" variant="outline-primary">Invitations</x-ui.button>
        @if ($canCreateUsers)<x-ui.button :href="route('users.create')">Invite user</x-ui.button>@endif
    </x-slot:actions>
</x-ui.page-header>

<form method="GET" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-lg-3 col-md-6">
            <label for="search" class="form-label">Search</label>
            <input id="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Name, email, employee code">
        </div>
        <div class="col-lg-2 col-md-6">
            <label for="role_id" class="form-label">Role</label>
            <select id="role_id" name="role_id" class="form-select">
                <option value="">All roles</option>
                @foreach ($roles as $role)<option value="{{ $role->id }}" @selected((string) request('role_id') === (string) $role->id)>{{ $role->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <label for="branch_id" class="form-label">Branch</label>
            <select id="branch_id" name="branch_id" class="form-select">
                <option value="">All branches</option>
                @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>{{ $branch->branch_name }}</option>@endforeach
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <label for="department" class="form-label">Department</label>
            <select id="department" name="department" class="form-select">
                <option value="">All departments</option>
                @foreach ($departments as $department)<option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>@endforeach
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">All statuses</option>
                @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended', 'invited' => 'Invited', 'locked' => 'Locked'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-lg-3 col-md-6 d-flex gap-2">
            <div class="flex-fill"><label for="date_from" class="form-label">Created from</label><input id="date_from" name="date_from" type="date" value="{{ request('date_from') }}" class="form-control"></div>
            <div class="flex-fill"><label for="date_to" class="form-label">To</label><input id="date_to" name="date_to" type="date" value="{{ request('date_to') }}" class="form-control"></div>
        </div>
        <div class="col-12 d-flex gap-2 justify-content-end">
            <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Clear</a>
            <button class="btn btn-primary" type="submit">Apply filters</button>
        </div>
    </div>
</form>

<x-ui.table>
    <thead><tr>
        <th>User</th><th>Employee code</th><th>Mobile</th><th>Department / designation</th>
        <th>Roles</th><th>Branches</th><th>Status</th><th>Last login</th><th class="text-end">Actions</th>
    </tr></thead>
    <tbody>
    @forelse ($users as $target)
        @php
            $membership = $target->tenantMemberships->first();
            $profile = $target->tenantProfiles->first();
            $login = $target->loginHistories->first();
            $isLocked = (bool) $target->securitySettings?->is_manually_locked || $target->securitySettings?->locked_until?->isFuture();
            $displayStatus = $isLocked ? 'locked' : $membership?->status;
            $statusClass = match ($displayStatus) {'active' => 'success', 'invited' => 'warning', 'suspended', 'locked' => 'danger', default => 'secondary'};
        @endphp
        <tr>
            <td>
                <div class="d-flex align-items-center gap-2">
                    @if ($target->profile?->profile_photo_path)
                        <img class="rounded-circle object-fit-cover" width="36" height="36" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($target->profile->profile_photo_path) }}" alt="">
                    @else
                        <span class="erp-avatar">{{ strtoupper(mb_substr($target->profile?->display_name ?: $target->name, 0, 1)) }}</span>
                    @endif
                    <span><a class="fw-semibold text-decoration-none" href="{{ route('users.show', $target) }}">{{ $target->profile?->display_name ?: $target->name }}</a><small class="d-block text-body-secondary">{{ $target->email }}</small></span>
                </div>
            </td>
            <td>{{ $profile?->employee_code ?: '—' }}</td>
            <td>{{ $target->profile?->mobile_number ?: '—' }}</td>
            <td>{{ $profile?->department ?: '—' }}<small class="d-block text-body-secondary">{{ $profile?->designation ?: '' }}</small></td>
            <td><span class="small">{{ implode(', ', $target->tenant_role_names) ?: '—' }}</span></td>
            <td><span class="small">{{ implode(', ', $target->branch_access_names) ?: '—' }}</span></td>
            <td><span class="badge text-bg-{{ $statusClass }}">{{ str($displayStatus ?: 'unknown')->title() }}</span></td>
            <td>{{ $login?->succeeded ? $login->occurred_at->diffForHumans() : '—' }}</td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('users.show', $target) }}">View</a>
                @if ($canEdit || $canActivate || $canDeactivate || $canSuspend || $canResetPassword || $canViewActivity)
                    @if ($canEdit && $membership?->status !== 'invited')
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('users.edit', $target) }}">Edit</a>
                    @endif
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            @foreach (['active' => [$canActivate, 'Activate'], 'inactive' => [$canDeactivate, 'Deactivate'], 'suspended' => [$canSuspend, 'Suspend']] as $state => [$allowed, $label])
                                @if ($allowed && $membership?->status !== $state)
                                    <form method="POST" action="{{ route('users.status', $target) }}" data-confirm="Change this user account status to {{ $state }}?">
                                        @csrf<input type="hidden" name="status" value="{{ $state }}">
                                        <button class="dropdown-item" type="submit">{{ $label }}</button>
                                    </form>
                                @endif
                            @endforeach
                            @if ($canSuspend)
                                <form method="POST" action="{{ route('users.lock', $target) }}" data-confirm="{{ $target->securitySettings?->is_manually_locked ? 'Unlock' : 'Lock' }} this user account?">
                                    @csrf<input type="hidden" name="locked" value="{{ $target->securitySettings?->is_manually_locked ? '0' : '1' }}">
                                    <button class="dropdown-item" type="submit">{{ $target->securitySettings?->is_manually_locked ? 'Unlock account' : 'Lock account' }}</button>
                                </form>
                            @endif
                            @if ($canResetPassword)
                            <form method="POST" action="{{ route('users.password-reset', $target) }}" data-confirm="Send a password reset link to {{ $target->email }}?">
                                @csrf<button class="dropdown-item" type="submit">Send password reset</button>
                            </form>
                            @endif
                            @if ($canViewActivity)<a class="dropdown-item" href="{{ route('users.activity', $target) }}">View activity</a>@endif
                        </div>
                    </div>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="9" class="text-center text-body-secondary py-5">No users match these filters. Invite a user to get started.</td></tr>
    @endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$users" /></x-slot:footer>
</x-ui.table>
@endsection
