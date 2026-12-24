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
        </div>
        <div class="col-xl-4">
            <section class="card mb-3">
                <div class="card-header bg-white"><h2 class="h6 mb-0">Assign roles <span class="text-danger">*</span></h2></div>
                <div class="card-body">
                    <p class="small text-body-secondary">Only roles whose permissions you are authorized to delegate are listed.</p>
                    @forelse ($roles as $role)
                        <label class="border rounded p-3 d-block mb-2">
                            <span class="d-flex gap-2 align-items-start">
                                <input type="checkbox" class="form-check-input mt-1" name="role_ids[]" value="{{ $role->id }}" @checked(in_array((string) $role->id, old('role_ids', []), true))>
                                <span><strong>{{ $role->name }}</strong><small class="d-block text-body-secondary">{{ $role->description ?: $role->category ?: $role->code }}</small>
                                    <small class="d-block mt-1">{{ $role->permissions->count() }} permissions</small></span>
                            </span>
                        </label>
                    @empty
                        <div class="alert alert-warning mb-0">Create and configure a role before inviting users.</div>
                    @endforelse
                    @error('role_ids')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                    @error('role_ids.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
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
