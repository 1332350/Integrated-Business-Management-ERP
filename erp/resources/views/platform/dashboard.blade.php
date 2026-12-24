@extends('layouts.app')

@section('title', 'Platform Dashboard')

@section('content')
<x-ui.page-header title="Platform administration" subtitle="SaaS-level operations are isolated from customer tenant roles." />

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Customer tenants</span><strong class="fs-4">{{ $tenantCount }}</strong></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Active tenants</span><strong class="fs-4">{{ $activeTenantCount }}</strong></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Platform users</span><strong class="fs-4">{{ $platformUserCount }}</strong></div></div>
    <div class="col-6 col-xl-3"><div class="card card-body h-100"><span class="small text-body-secondary">Active platform roles</span><strong class="fs-4">{{ $platformRoleCount }}</strong></div></div>
</div>

<div class="alert alert-info" role="status">Platform access is granted only by an explicit operator action. Tenant users and tenant permissions cannot access platform administration.</div>

<div class="card shadow-sm">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Recent platform activity</h2></div>
    <div class="list-group list-group-flush">
        @forelse ($recentActivities as $activity)
            <div class="list-group-item d-flex justify-content-between gap-3">
                <span>{{ str($activity->action)->replace('.', ' ')->headline() }}<small class="d-block text-body-secondary">{{ $activity->actor?->name ?? 'System' }}</small></span>
                <time class="small text-body-secondary">{{ $activity->occurred_at->format('M j, Y H:i') }}</time>
            </div>
        @empty
            <div class="list-group-item text-body-secondary">No platform activity recorded yet.</div>
        @endforelse
    </div>
</div>
@endsection
