@extends('layouts.app')

@section('title', 'Create customer tenant')

@section('content')
<x-ui.page-header title="Create customer tenant" subtitle="Create an isolated customer workspace. Company Owner assignment is not part of tenant creation." />

<div class="card erp-card">
    <div class="card-body">
        <form method="POST" action="{{ route('platform.tenants.store') }}" class="row g-3" data-loading-form>
            @csrf
            <div class="col-md-6">
                <label for="name" class="form-label">Tenant name <span class="text-danger">*</span></label>
                <input id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" maxlength="160" required autofocus>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="code" class="form-label">Unique tenant code <span class="text-danger">*</span></label>
                <input id="code" name="code" value="{{ old('code') }}" class="form-control @error('code') is-invalid @enderror" maxlength="160" pattern="[A-Za-z0-9_-]+" required>
                <div class="form-text">Stored in the existing tenant slug field.</div>
                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="contact_email" class="form-label">Contact email</label>
                <input id="contact_email" name="contact_email" type="email" value="{{ old('contact_email') }}" class="form-control @error('contact_email') is-invalid @enderror" maxlength="255">
                @error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="contact_phone" class="form-label">Contact phone</label>
                <input id="contact_phone" name="contact_phone" value="{{ old('contact_phone') }}" class="form-control @error('contact_phone') is-invalid @enderror" maxlength="40">
                @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <div class="alert alert-info mb-0">This creates an active tenant only. It does not create a company, tenant membership, or Company Owner.</div>
            </div>
            <div class="col-12 d-flex gap-2">
                <x-ui.button type="submit" :loading="true">Create tenant</x-ui.button>
                <a class="btn btn-outline-secondary" href="{{ route('platform.tenants.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
