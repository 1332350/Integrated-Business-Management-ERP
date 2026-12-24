@extends('layouts.app')

@section('title', 'Permission Matrix')

@section('content')
<x-ui.page-header :title="'Permissions · '.$role->name" subtitle="Direct grants for this role. User permissions merge across active roles; explicit user Deny overrides an Allow.">
    <x-slot:actions><x-ui.button :href="route('roles.show', $role)" variant="outline-secondary">Back to role</x-ui.button></x-slot:actions>
</x-ui.page-header>

@if ($role->is_protected || $role->is_system)
    <div class="alert alert-info" role="status">This protected system role is read-only. Clone a template to create an editable tenant role.</div>
@endif

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div>
            <strong>{{ $role->name }}</strong>
            <div class="small text-body-secondary">Direct permissions only; no role inheritance is configured.</div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <span class="badge text-bg-primary"><span data-permission-selected-count>{{ count($selectedPermissionIds) }}</span> selected</span>
            <input type="search" class="form-control form-control-sm" placeholder="Search permissions" aria-label="Search permissions" data-permission-search>
        </div>
    </div>
    <form id="role-permission-matrix" method="POST" action="{{ route('roles.permissions.update', $role) }}">
        @csrf
        @method('PUT')
        <div class="accordion accordion-flush" id="permission-matrix">
            @foreach ($modules as $module)
                @if ($module->permissions->isNotEmpty())
                    <section class="accordion-item" data-permission-module-row data-module-name="{{ strtolower($module->name) }}">
                        <h2 class="accordion-header" id="module-heading-{{ $module->id }}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#module-{{ $module->id }}" aria-expanded="false" aria-controls="module-{{ $module->id }}">
                                <span class="d-flex w-100 justify-content-between align-items-center me-3">
                                    <span><strong>{{ $module->name }}</strong><small class="d-block text-body-secondary">{{ $module->permissions->count() }} applicable permissions</small></span>
                                    <span class="badge text-bg-light border"><span data-permission-module-count="{{ $module->id }}">{{ $module->permissions->whereIn('id', $selectedPermissionIds)->count() }}</span> selected</span>
                                </span>
                            </button>
                        </h2>
                        <div id="module-{{ $module->id }}" class="accordion-collapse collapse" aria-labelledby="module-heading-{{ $module->id }}" data-bs-parent="#permission-matrix">
                            <div class="accordion-body">
                                <div class="d-flex gap-2 mb-3">
                                    <button class="btn btn-sm btn-outline-primary" type="button" data-permission-module-action="select" data-permission-module="{{ $module->id }}">Select all</button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-permission-module-action="clear" data-permission-module="{{ $module->id }}">Clear module</button>
                                </div>
                                <div class="row g-2">
                                    @foreach ($module->permissions as $permission)
                                        <div class="col-lg-6" data-permission-row data-permission-code="{{ strtolower($permission->code) }}" data-permission-module-id="{{ $module->id }}">
                                            <label class="d-flex gap-2 align-items-start border rounded p-3 h-100 {{ $permission->is_restricted ? 'border-warning-subtle' : '' }}">
                                                <input
                                                    class="form-check-input mt-1"
                                                    type="checkbox"
                                                    name="permission_ids[]"
                                                    value="{{ $permission->id }}"
                                                    data-permission-checkbox
                                                    data-permission-module-id="{{ $module->id }}"
                                                    @checked(in_array($permission->id, $selectedPermissionIds, true))
                                                    @disabled($role->is_protected || $role->is_system || $permission->is_owner_protected)
                                                >
                                                <span class="flex-grow-1">
                                                    <strong class="small">{{ $permission->code }}</strong>
                                                    <small class="d-block text-body-secondary">{{ $permission->description }}</small>
                                                    @if ($permission->is_restricted)<span class="badge text-bg-warning mt-2">Restricted</span>@endif
                                                    @if ($permission->is_owner_protected)<span class="badge text-bg-primary mt-2">Owner protected</span>@endif
                                                </span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </section>
                @endif
            @endforeach
        </div>
        @if ($modules->isEmpty())
            <div class="p-4 text-center text-body-secondary">The permission catalogue is not seeded yet.</div>
        @endif
        <div class="card-body border-top">
            <label for="reason" class="form-label">Reason for restricted permission changes</label>
            <textarea id="reason" name="reason" class="form-control" rows="2" maxlength="1000" placeholder="Required when adding or removing restricted permissions"></textarea>
            @error('reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center gap-2">
            <span class="small text-body-secondary">Restricted grants are audited and require a reason.</span>
            @unless ($role->is_protected || $role->is_system)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#confirm-permission-save">Save permission changes</button>
            @endunless
        </div>
    </form>
</div>

<x-ui.modal id="confirm-permission-save" title="Save permission changes?">
    <p class="mb-0">These permissions affect what every user assigned this role can do. Continue only if you are authorized to delegate all selected permissions.</p>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Review changes</button>
        <button type="submit" form="role-permission-matrix" class="btn btn-primary" data-loading-button data-loading-text="Saving…">Save changes</button>
    </x-slot:footer>
</x-ui.modal>
@endsection
