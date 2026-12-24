@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
<section class="erp-login-page">
    <aside class="erp-login-aside" aria-label="ERP platform information">
        <div class="erp-login-decoration erp-login-decoration-one"></div>
        <div class="erp-login-decoration erp-login-decoration-two"></div>
        <div class="erp-login-aside-content">
            <a href="{{ route('login') }}" class="erp-login-brand" aria-label="Integrated Business Management ERP home">
                <span class="erp-login-mark" aria-hidden="true">IB</span>
                <span>
                    <strong>Integrated Business Management ERP</strong>
                    <small>Business management workspace</small>
                </span>
            </a>

            <div class="erp-login-intro">
                <span class="erp-login-aside-label">ONE CONNECTED WORKSPACE</span>
                <h2>Bring every part of your business into focus.</h2>
                <p>Keep company information, branches, and warehouses organized in one secure place.</p>
            </div>

            <div class="erp-login-visual" aria-hidden="true">
                <div class="erp-login-visual-heading">
                    <span>Business overview</span>
                    <span class="erp-login-visual-status">Workspace ready</span>
                </div>
                <div class="erp-login-visual-row">
                    <span class="erp-login-visual-icon">C</span>
                    <span><strong>Company profile</strong><small>Centralized information</small></span>
                    <span class="erp-login-visual-check">✓</span>
                </div>
                <div class="erp-login-visual-row">
                    <span class="erp-login-visual-icon">B</span>
                    <span><strong>Branch operations</strong><small>Every location connected</small></span>
                    <span class="erp-login-visual-check">✓</span>
                </div>
                <div class="erp-login-visual-row">
                    <span class="erp-login-visual-icon">W</span>
                    <span><strong>Warehouse visibility</strong><small>Organized and in control</small></span>
                    <span class="erp-login-visual-check">✓</span>
                </div>
            </div>
        </div>
    </aside>

    <main class="erp-login-main">
        <div class="erp-login-card">
            <div class="erp-login-eyebrow">ADMINISTRATOR ACCESS</div>
            <h1>Sign in to your account</h1>
            <p class="text-body-secondary mb-4">Enter your administrator credentials to continue.</p>

            <form method="POST" action="{{ route('login.store') }}" data-loading-form>
                @csrf
                <x-ui.form-field class="mb-3" name="email" label="Email address" type="email" :value="old('email')" autocomplete="username" required autofocus />

                <div class="mb-3">
                    <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="form-control @error('password') is-invalid @enderror"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="btn btn-outline-secondary erp-password-toggle"
                            data-password-toggle="password"
                            aria-controls="password"
                            aria-label="Show password"
                            aria-pressed="false"
                        >Show</button>
                    </div>
                    @error('password')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input id="remember" name="remember" value="1" type="checkbox" class="form-check-input" @checked(old('remember'))>
                        <label for="remember" class="form-check-label">Remember me</label>
                    </div>
                    <a class="small" href="{{ route('password.request') }}">Forgot password?</a>
                </div>

                <x-ui.button type="submit" class="w-100" :loading="true">Sign in</x-ui.button>
            </form>

            <p class="erp-login-help small text-body-secondary mb-0">Need administrator access? Contact your system administrator.</p>
        </div>
    </main>
</section>
@endsection
