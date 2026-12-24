@extends('layouts.app')

@section('title', 'User Management')

@section('content')
<x-ui.page-header title="User management" subtitle="Monitor workspace membership, invitations and account activity.">
    <x-slot:actions>
        @if ($canCreateUsers)
            <x-ui.button :href="route('users.create')">Invite user</x-ui.button>
        @endif
        <x-ui.button :href="route('users.index')" variant="outline-primary">View users</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="row g-3 mb-4">
    @foreach ([
        ['Total users', $stats['total'], 'users.index', 'text-primary'],
        ['Active', $stats['active'], 'users.index?status=active', 'text-success'],
        ['Inactive', $stats['inactive'], 'users.index?status=inactive', 'text-secondary'],
        ['Pending invitations', $stats['pending'], 'users.invitations.index', 'text-warning'],
        ['Suspended', $stats['suspended'], 'users.index?status=suspended', 'text-danger'],
        ['Locked', $stats['locked'], 'users.index?status=locked', 'text-danger'],
    ] as [$label, $value, $route, $color])
        <div class="col-6 col-xl-2">
            <a class="card h-100 text-decoration-none text-reset" href="{{ str_contains($route, '?') ? route('users.index', ['status' => str($route)->after('?status=')->toString()]) : route($route) }}">
                <div class="card-body">
                    <div class="small text-body-secondary">{{ $label }}</div>
                    <div class="fs-3 fw-semibold {{ $color }}">{{ number_format($value) }}</div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-3">
    <div class="col-12"><section class="card">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Users by branch</h2></div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Branch</th><th>Code</th><th class="text-end">Active users with access</th></tr></thead>
            <tbody>
            @forelse ($usersByBranch as $branchStats)
                <tr><td>{{ $branchStats['branch']->branch_name }}</td><td class="font-monospace">{{ $branchStats['branch']->branch_code }}</td><td class="text-end">{{ $branchStats['users_count'] }}</td></tr>
            @empty<tr><td colspan="3" class="text-center text-body-secondary py-4">No branches are assigned to this workspace.</td></tr>@endforelse
            </tbody>
        </table></div>
    </section></div>
</div>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Users by role</h2>
                <a href="{{ route('roles.index') }}" class="small">Manage roles</a>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Role</th><th class="text-end">Assigned users</th></tr></thead>
                    <tbody>
                    @forelse ($roles as $role)
                        <tr><td><a href="{{ route('roles.show', $role) }}">{{ $role->name }}</a></td><td class="text-end">{{ $role->users_count }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="text-center text-body-secondary py-4">No roles are configured.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="card h-100">
            <div class="card-header bg-white"><h2 class="h6 mb-0">Recent user activity</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($recentActivities as $activity)
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <div><div class="fw-semibold">{{ str($activity->action)->replace('.', ' ')->title() }}</div>
                            <div class="small text-body-secondary">{{ $activity->targetUser?->name ?? 'Account' }} · by {{ $activity->actor?->name ?? 'System' }}</div></div>
                        <time class="small text-body-secondary text-nowrap" datetime="{{ $activity->occurred_at->toIso8601String() }}">{{ $activity->occurred_at->diffForHumans() }}</time>
                    </div>
                @empty
                    <div class="list-group-item text-center text-body-secondary py-4">No user activity has been recorded yet.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
