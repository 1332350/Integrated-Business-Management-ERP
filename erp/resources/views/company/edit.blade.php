@extends('layouts.app')

@section('title', 'Company Profile')

@section('content')
@php($tenantProfile = request()->routeIs('tenant.company.*'))
<x-ui.page-header :title="$company ? 'Company profile' : 'Set up your company'" subtitle="Manage organization details and tax defaults used across the ERP." />

<form method="POST" action="{{ $tenantProfile ? route('tenant.company.save') : route('company.save') }}" enctype="multipart/form-data" class="card shadow-sm" data-loading-form>
    @csrf
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-md-4">
                <label for="company_code" class="form-label">Company code <span class="text-danger">*</span></label>
                <input id="company_code" name="company_code" value="{{ old('company_code', $company?->company_code) }}" class="form-control @error('company_code') is-invalid @enderror" maxlength="24" required>
                @error('company_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8">
                <label for="name" class="form-label">Company name <span class="text-danger">*</span></label>
                <input id="name" name="name" value="{{ old('name', $company?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="160" required>
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="legal_name" class="form-label">Legal company name</label>
                <input id="legal_name" name="legal_name" value="{{ old('legal_name', $company?->legal_name) }}" class="form-control @error('legal_name') is-invalid @enderror" maxlength="160">
                @error('legal_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="default_language" class="form-label">Default language</label>
                <input id="default_language" name="default_language" value="{{ old('default_language', $company?->default_language ?? 'en') }}" class="form-control @error('default_language') is-invalid @enderror" maxlength="10" placeholder="en">
                @error('default_language') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="registration_number" class="form-label">Registration number</label>
                <input id="registration_number" name="registration_number" value="{{ old('registration_number', $company?->registration_number) }}" class="form-control @error('registration_number') is-invalid @enderror" maxlength="100">
                @error('registration_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="vat_registration_number" class="form-label">VAT registration number</label>
                <input id="vat_registration_number" name="vat_registration_number" value="{{ old('vat_registration_number', $company?->vat_registration_number) }}" class="form-control @error('vat_registration_number') is-invalid @enderror" maxlength="100">
                @error('vat_registration_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <label for="address" class="form-label">Address</label>
                <textarea id="address" name="address" rows="3" class="form-control @error('address') is-invalid @enderror">{{ old('address', $company?->address) }}</textarea>
                @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="telephone" class="form-label">Telephone</label>
                <input id="telephone" name="telephone" value="{{ old('telephone', $company?->telephone) }}" class="form-control @error('telephone') is-invalid @enderror" maxlength="40">
                @error('telephone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="email" class="form-label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $company?->email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="255">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="website" class="form-label">Website</label>
                <input id="website" name="website" type="url" value="{{ old('website', $company?->website) }}" class="form-control @error('website') is-invalid @enderror" maxlength="255" placeholder="https://example.com">
                @error('website') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="currency_code" class="form-label">Currency code</label>
                <input id="currency_code" name="currency_code" value="{{ old('currency_code', $company?->currency_code) }}" class="form-control @error('currency_code') is-invalid @enderror" maxlength="3" pattern="[A-Za-z]{3}" placeholder="e.g. USD">
                <div class="form-text">Three-letter ISO 4217 code.</div>
                @error('currency_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="logo" class="form-label">Company logo</label>
                <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" class="form-control @error('logo') is-invalid @enderror">
                <div class="form-text">JPEG, PNG, or WebP; maximum 2 MB.</div>
                @error('logo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                @if ($company?->logo_path)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->logo_path) }}" alt="Current company logo" class="img-thumbnail mt-2" style="max-height: 96px">
                @endif
            </div>
            <div class="col-md-4">
                <label for="tax_name" class="form-label">Tax name</label>
                <input id="tax_name" name="tax_name" value="{{ old('tax_name', $company?->tax_name) }}" class="form-control @error('tax_name') is-invalid @enderror" maxlength="80" placeholder="VAT, GST, etc.">
                @error('tax_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="tax_rate" class="form-label">Tax rate (%) <span class="text-danger">*</span></label>
                <input id="tax_rate" name="tax_rate" type="number" min="0" max="100" step="0.01" value="{{ old('tax_rate', $company?->tax_rate ?? '0.00') }}" class="form-control @error('tax_rate') is-invalid @enderror" required>
                @error('tax_rate') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="tax_enabled" value="0">
                    <input id="tax_enabled" name="tax_enabled" value="1" type="checkbox" class="form-check-input" @checked(old('tax_enabled', $company?->tax_enabled ?? false))>
                    <label for="tax_enabled" class="form-check-label">Enable company tax</label>
                </div>
            </div>
            @unless ($tenantProfile)
                <div class="col-12">
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch">
                        <input id="is_active" name="is_active" value="1" type="checkbox" class="form-check-input" @checked(old('is_active', $company?->is_active ?? true))>
                        <label for="is_active" class="form-check-label">Company is active</label>
                    </div>
                </div>
            @endunless
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between">
        <x-ui.button :href="route($tenantProfile ? 'tenant.dashboard' : 'dashboard')" variant="outline-secondary">Cancel</x-ui.button>
        <x-ui.button type="submit" :loading="true">Save company profile</x-ui.button>
    </div>
</form>
@endsection
