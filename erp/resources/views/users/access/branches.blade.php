@extends('layouts.app')

@section('title', 'Branch Access')

@section('content')
<x-ui.page-header title="Branch access" :subtitle="'Configure authorized branches for '.$target->name">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('users.branch-access.update', $target) }}" data-loading-form>
    @csrf
    @method('PUT')
    <section class="card mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Access scope</h2></div>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="all_branches" name="all_branches" value="1" @checked(old('all_branches', $policy?->all_branches))>
                <label class="form-check-label fw-semibold" for="all_branches">All active branches in this workspace</label>
            </div>
            <div class="form-check ms-4">
                <input class="form-check-input" type="checkbox" id="all_branches_read_only" name="all_branches_read_only" value="1" @checked(old('all_branches_read_only', $policy?->all_branches_read_only ?? true))>
                <label class="form-check-label" for="all_branches_read_only">Read-only access when all branches are selected</label>
            </div>
            <div class="col-md-6 mt-3">
                <label for="default_branch_id" class="form-label">Default branch</label>
                <select id="default_branch_id" name="default_branch_id" class="form-select">
                    <option value="">No default branch</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) old('default_branch_id', $policy?->default_branch_id) === (string) $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>@endforeach
                </select>
            </div>
            @error('branch_access')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            @error('default_branch_id')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        </div>
    </section>

    <section class="card mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Selected branches</h2></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Branch</th><th>Company</th><th>Access level</th></tr></thead>
                <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td><strong>{{ $branch->branch_name }}</strong><small class="d-block text-body-secondary">{{ $branch->branch_code }}</small></td>
                        <td>{{ $branch->company?->name }}</td>
                        <td><label class="visually-hidden" for="branch-access-{{ $branch->id }}">Access for {{ $branch->branch_name }}</label>
                            <select id="branch-access-{{ $branch->id }}" name="branch_access[{{ $branch->id }}]" class="form-select form-select-sm">
                                <option value="">No access</option>
                                <option value="read_only" @selected(old("branch_access.{$branch->id}", $selectedAccess[$branch->id] ?? '') === 'read_only')>Read only</option>
                                <option value="manage" @selected(old("branch_access.{$branch->id}", $selectedAccess[$branch->id] ?? '') === 'manage')>Manage</option>
                            </select>
                        </td>
                    </tr>
                @empty<tr><td colspan="3" class="text-center text-body-secondary py-4">No active branches are assigned to this workspace.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="row g-3">
        <div class="col-md-8"><label for="reason" class="form-label">Reason for change</label><textarea id="reason" name="reason" rows="2" class="form-control" maxlength="1000">{{ old('reason') }}</textarea></div>
        <div class="col-md-4 d-flex align-items-end justify-content-end gap-2"><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Cancel</x-ui.button><button class="btn btn-primary" type="submit">Save branch access</button></div>
    </div>
</form>
@endsection
