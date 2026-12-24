@extends('layouts.app')

@section('title', 'Accept Invitation')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6 col-xl-5">
        <section class="card shadow-sm">
            <div class="card-body p-4 p-lg-5">
                <div class="mb-4">
                    <span class="erp-brand-mark mb-3 d-inline-flex">E</span>
                    <h1 class="h3">Join {{ $invitation->tenant->name }}</h1>
                    <p class="text-body-secondary mb-0">Set a secure password for <strong>{{ $invitation->email }}</strong>.</p>
                </div>
                <form method="POST" action="{{ route('user-invitations.accept.store', $token) }}" data-loading-form>
                    @csrf
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password" minlength="12">
                            <button class="btn btn-outline-secondary" type="button" data-password-toggle="password" aria-label="Show password">Show</button>
                        </div>
                        @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <div class="form-text">At least 12 characters, including letters and numbers.</div>
                    </div>
                    <div class="mb-4">
                        <label for="password_confirmation" class="form-label">Confirm password</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" required autocomplete="new-password">
                    </div>
                    @error('token')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    <button class="btn btn-primary w-100" type="submit">Accept invitation</button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
