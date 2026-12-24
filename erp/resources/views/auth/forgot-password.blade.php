@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
<section class="erp-login-page">
    <main class="erp-login-main mx-auto">
        <div class="erp-login-card">
            <div class="erp-login-eyebrow">ACCOUNT RECOVERY</div>
            <h1>Forgot password</h1>
            <p class="text-body-secondary mb-4">Enter your account email to receive a secure reset link.</p>

            <form method="POST" action="{{ route('password.email') }}" data-loading-form>
                @csrf
                <x-ui.form-field class="mb-3" name="email" label="Email address" type="email" :value="old('email')" autocomplete="username" required autofocus />
                <x-ui.button type="submit" class="w-100" :loading="true">Send reset link</x-ui.button>
            </form>

            <div class="mt-3 text-center">
                <a href="{{ route('login') }}">Back to sign in</a>
            </div>
        </div>
    </main>
</section>
@endsection
