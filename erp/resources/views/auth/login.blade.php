@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
<section class="erp-login-page">
    <div class="erp-login-main">
        <a href="{{ route('login') }}" class="erp-login-brand" aria-label="Integrated Business Management ERP home">
            <span class="erp-login-mark" aria-hidden="true">IB</span>
            <span>
                <strong>Integrated Business Management ERP</strong>
                <small>Business management workspace</small>
            </span>
        </a>

        <div class="erp-login-form-wrap">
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
                    <span class="small text-body-secondary">Secure administrator sign-in</span>
                </div>

                <x-ui.button type="submit" class="w-100" :loading="true">Sign in</x-ui.button>
            </form>

            <p class="erp-login-help small text-body-secondary mb-0">
                Need administrator access? Contact your system administrator.
            </p>
        </div>
    </div>

    <aside class="erp-login-aside" aria-label="ERP platform information">
        <div class="erp-login-decoration erp-login-decoration-one"></div>
        <div class="erp-login-decoration erp-login-decoration-two"></div>
        <div class="erp-login-aside-content">
            <span class="erp-login-aside-label">ONE CONNECTED WORKSPACE</span>
            <h2>Manage every location with confidence.</h2>
            <p>Keep company information, branches, and warehouses organized in one secure place.</p>
            <div class="erp-login-aside-rule"></div>
            <div class="small">Integrated Business Management ERP</div>
        </div>
    </aside>
</section>
@endsection
