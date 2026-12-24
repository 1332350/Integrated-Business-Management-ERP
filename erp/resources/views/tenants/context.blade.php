@extends('layouts.app')

@section('title', 'Select workspace')

@section('content')
<x-ui.page-header title="Select a workspace" subtitle="Choose an active tenant workspace you are authorized to access." />

@if ($tenants->isEmpty())
    <div class="card card-body text-center py-5">
        <h2 class="h5">No active workspace memberships</h2>
        <p class="text-body-secondary mb-0">Ask your organization administrator to invite you to a tenant workspace.</p>
    </div>
@else
    <div class="row g-3">
        @foreach ($tenants as $tenant)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100 shadow-sm">
                    <div class="card-body">
                        <h2 class="h5">{{ $tenant->name }}</h2>
                        <p class="small text-body-secondary">{{ $tenant->slug }}</p>
                        <form method="POST" action="{{ route('tenant.context.store') }}">
                            @csrf
                            <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
                            <x-ui.button type="submit" class="w-100" :loading="true">
                                {{ $currentTenant?->is($tenant) ? 'Continue in workspace' : 'Open workspace' }}
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
