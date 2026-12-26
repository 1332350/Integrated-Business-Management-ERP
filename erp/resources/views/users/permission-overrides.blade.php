@extends('layouts.app')

@section('title', 'Permission Overrides')

@section('content')
<x-ui.page-header title="Permission overrides" :subtitle="'Effective access exceptions for '.$target->name">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>

<div class="alert alert-info">Role permissions are inherited by default. An explicit Deny takes precedence over role grants; protected ownership permissions cannot be overridden. Permission changes are audited.</div>
<form method="POST" action="{{ route('users.branch-permissions.update', $target) }}" class="card mb-4" data-loading-form>
    @csrf
    @method('PUT')
    <div class="card-header bg-white"><h2 class="h6 mb-0">Shop-scoped permissions</h2></div>
    <div class="card-body">
        @forelse ($branches->whereIn('id', $assignedBranchIds) as $branch)
            <details class="border rounded p-3 mb-3" open>
                <summary class="fw-semibold">{{ $branch->branch_name }} · {{ $branch->branch_code }}</summary>
                <div class="row g-2 mt-2">
                    @foreach ($modules as $module)
                        <div class="col-md-6">
                            <details class="border rounded p-2">
                                <summary class="small fw-semibold">{{ $module->name }}</summary>
                                <div class="mt-2">
                                    @foreach ($module->permissions as $permission)
                                        @if (in_array((int) $permission->id, $delegablePermissionIds, true))
                                            @php
                                                $assignment = $branchAssignments->get($branch->id.'-'.$permission->id);
                                            @endphp
                                            <label class="d-block small mb-1">
                                                <input type="checkbox" name="branch_permissions[{{ $branch->id }}][]"
                                                    value="{{ $permission->id }}"
                                                    @checked(old("branch_permissions.{$branch->id}", $assignment ? [$permission->id] : []) && in_array((string) $permission->id, (array) old("branch_permissions.{$branch->id}", $assignment ? [$permission->id] : []), true))>
                                                {{ $permission->name }}
                                            </label>
                                        @endif
                                    @endforeach
                                </div>
                            </details>
                        </div>
                    @endforeach
                </div>
            </details>
        @empty
            <div class="text-body-secondary">Assign at least one branch before configuring shop-scoped permissions.</div>
        @endforelse
    </div>
    <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" type="submit" @disabled($branches->whereIn('id', $assignedBranchIds)->isEmpty())>Save shop permissions</button></div>
</form>
<form method="POST" action="{{ route('users.permission-overrides.update', $target) }}" data-loading-form>
    @csrf
    @method('PUT')
    <div class="mb-3"><label for="permission-search" class="form-label">Search permissions</label><input id="permission-search" class="form-control" data-permission-search placeholder="Search by module or permission code"></div>
    @foreach ($modules as $module)
        <details class="card mb-3" data-permission-module-row data-module-name="{{ strtolower($module->name.' '.$module->code) }}" open>
            <summary class="card-header bg-white fw-semibold">{{ $module->name }} <span class="small text-body-secondary">· {{ $module->permissions->count() }} permissions</span></summary>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Permission</th><th>Role grant</th><th>Override / reason</th><th>Effective</th><th>Updated</th></tr></thead>
                <tbody>
                @foreach ($module->permissions as $permission)
                    @php
                        $override = $currentOverrides->get($permission->id);
                        $effect = old("overrides.{$permission->id}.effect", $override?->effect ?: 'inherit');
                        $roleGranted = in_array($permission->id, $rolePermissionIds, true);
                        $effective = in_array($permission->code, $effectiveCodes, true);
                    @endphp
                    <tr data-permission-row data-permission-code="{{ strtolower($permission->code) }}">
                        <td><strong class="font-monospace">{{ $permission->code }}</strong><small class="d-block text-body-secondary">{{ $permission->description ?: $permission->name }}</small>
                            @if ($permission->is_restricted)<span class="badge text-bg-warning mt-1">Restricted</span>@endif
                            @if ($permission->is_owner_protected)<span class="badge text-bg-primary mt-1">Owner protected</span>@endif
                        </td>
                        <td>{{ $roleGranted ? 'Granted' : 'Not granted' }}</td>
                        <td>
                            @if ($permission->is_owner_protected)
                                <span class="small text-body-secondary">Not overridable</span>
                            @else
                                <label class="visually-hidden" for="override-{{ $permission->id }}">Override {{ $permission->code }}</label>
                                <select id="override-{{ $permission->id }}" name="overrides[{{ $permission->id }}][effect]" class="form-select form-select-sm">
                                    @foreach (['inherit' => 'Inherit', 'allow' => 'Allow', 'deny' => 'Deny'] as $value => $label)
                                        <option value="{{ $value }}" @selected($effect === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <textarea name="overrides[{{ $permission->id }}][reason]" class="form-control form-control-sm mt-1" rows="1" maxlength="1000" aria-label="Reason for {{ $permission->code }}">{{ old("overrides.{$permission->id}.reason", $override?->reason) }}</textarea>
                            @endif
                        </td>
                        <td><span class="badge text-bg-{{ $effective ? 'success' : 'secondary' }}">{{ $effective ? 'Allowed' : 'Denied' }}</span></td>
                        <td><span class="small text-body-secondary">{{ $override?->updated_at ? \Illuminate\Support\Carbon::parse($override->updated_at)->toDayDateTimeString() : '—' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </details>
    @endforeach
    <div class="d-flex justify-content-end gap-2">
        <x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Cancel</x-ui.button>
        <button class="btn btn-primary" type="submit">Save overrides</button>
    </div>
</form>
@endsection
