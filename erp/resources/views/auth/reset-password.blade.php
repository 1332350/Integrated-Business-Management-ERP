@extends('layouts.app')

@section('title', 'Reset password')

@section('content')
<section class="erp-login-page">
    <main class="erp-login-main mx-auto">
        <div class="erp-login-card">
            <div class="erp-login-eyebrow">SECURE PASSWORD RESET</div>
            <h1>Reset password</h1>

            <form method="POST" action="{{ route('password.update') }}" data-loading-form>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <x-ui.form-field class="mb-3" name="email" label="Email address" type="email" :value="old('email', $email)" autocomplete="username" required />
                <x-ui.form-field class="mb-3" name="password" label="New password" type="password" autocomplete="new-password" required />
                <x-ui.form-field class="mb-4" name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
                <x-ui.button type="submit" class="w-100" :loading="true">Reset password</x-ui.button>
            </form>
        </div>
    </main>
</section>
@endsection
