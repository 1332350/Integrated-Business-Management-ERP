@extends('layouts.app')

@section('title', 'Change password')

@section('content')
<section class="erp-page-header">
    <div>
        <span class="erp-page-eyebrow">ACCOUNT SECURITY</span>
        <h1>Change password</h1>
        @if ($passwordExpired)
            <p class="text-danger mb-0">Your password has expired. Update it before accessing the ERP.</p>
        @else
            <p class="text-body-secondary mb-0">Choose a new password that meets the account password policy.</p>
        @endif
    </div>
</section>

<div class="card erp-card">
    <div class="card-body">
        <form method="POST" action="{{ route('password.change.update') }}" class="col-lg-7" data-loading-form>
            @csrf
            @method('PUT')
            <x-ui.form-field class="mb-3" name="current_password" label="Current password" type="password" autocomplete="current-password" required />
            <x-ui.form-field class="mb-3" name="password" label="New password" type="password" autocomplete="new-password" required />
            <x-ui.form-field class="mb-4" name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />

            <div class="d-flex gap-2">
                <x-ui.button type="submit" :loading="true">Change password</x-ui.button>
            </div>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="mt-3">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">Sign out</button>
        </form>
    </div>
</div>
@endsection
