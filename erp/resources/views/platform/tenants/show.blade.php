@extends('layouts.app')

@section('title', $tenant->name)

@section('content')
<x-ui.page-header :title="$tenant->name" subtitle="Customer tenant details and company onboarding.">
    <x-slot:actions>
        <a class="btn btn-outline-secondary" href="{{ route('platform.tenants.index') }}">Back to tenants</a>
        @if (auth()->user()->platformRoles()->where('platform_roles.code', 'platform-super-admin')->where('platform_roles.is_active', true)->exists())
            <form method="POST" action="{{ route('platform.tenants.status', $tenant) }}" data-confirm="{{ $tenant->status === 'active' ? 'Suspend' : 'Activate' }} this customer tenant?">
                @csrf
                <input type="hidden" name="status" value="{{ $tenant->status === 'active' ? 'suspended' : 'active' }}">
                <button class="btn {{ $tenant->status === 'active' ? 'btn-outline-danger' : 'btn-outline-success' }}" type="submit">
                    {{ $tenant->status === 'active' ? 'Suspend tenant' : 'Activate tenant' }}
                </button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@php
    $completedSteps = collect($onboardingSteps)->filter()->count();
    $onboardingProgress = (int) round($completedSteps / count($onboardingSteps) * 100);
    $currentStep = array_search(false, array_values($onboardingSteps), true);
@endphp
<section class="card erp-card mb-4" aria-labelledby="onboarding-progress-heading">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h2 id="onboarding-progress-heading" class="h5 mb-1">Customer onboarding</h2>
                <p class="small text-body-secondary mb-0">Complete each stage in order. The Company Owner activates their account from a secure invitation.</p>
            </div>
            <span class="badge text-bg-primary">Step {{ $currentStep === false ? count($onboardingSteps) : $currentStep + 1 }} of {{ count($onboardingSteps) }}</span>
        </div>
        <div class="progress mb-3" role="progressbar" aria-label="Onboarding progress" aria-valuenow="{{ $onboardingProgress }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar" style="width: {{ $onboardingProgress }}%">{{ $onboardingProgress }}%</div>
        </div>
        <ol class="row row-cols-1 row-cols-md-3 row-cols-xl-5 g-2 list-unstyled mb-0">
            @foreach ($onboardingSteps as $step => $complete)
                <li class="col">
                    <div class="border rounded p-2 h-100 d-flex align-items-center gap-2">
                        <span class="badge {{ $complete ? 'text-bg-success' : ($loop->iteration === ($currentStep === false ? count($onboardingSteps) : $currentStep + 1) ? 'text-bg-primary' : 'text-bg-secondary') }}">
                            {{ $complete ? '✓' : $loop->iteration }}
                        </span>
                        <span class="small {{ $complete ? 'fw-semibold' : '' }}">{{ $step }}</span>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card erp-card h-100"><div class="card-body">
            <div class="small text-body-secondary">Tenant code</div>
            <div class="fw-semibold"><code>{{ $tenant->slug }}</code></div>
            <div class="small text-body-secondary mt-3">Status</div>
            <x-ui.status-badge :active="$tenant->status === 'active'" :active-label="'Active'" :inactive-label="'Suspended'" />
            <div class="small text-body-secondary mt-3">Contact email</div>
            <div>{{ $tenant->settings['contact_email'] ?? 'Not provided' }}</div>
            <div class="small text-body-secondary mt-3">Contact phone</div>
            <div>{{ $tenant->settings['contact_phone'] ?? 'Not provided' }}</div>
            <div class="small text-body-secondary mt-3">Created</div>
            <div>{{ $tenant->created_at?->format('M j, Y H:i') }}</div>
        </div></div>
    </div>
    <div class="col-md-6">
        <div class="card erp-card h-100"><div class="card-body">
            <h2 class="h6">Company profiles</h2>
            @forelse ($tenant->companies as $company)
                <div class="border rounded p-3 mb-2">
                    <div class="fw-semibold">{{ $company->name }}</div>
                    <div class="small text-body-secondary"><code>{{ $company->company_code }}</code></div>
                    <div class="small">{{ $company->email ?? 'No company email' }} · {{ $company->telephone ?? 'No phone' }}</div>
                    <form method="POST" action="{{ route('platform.tenants.companies.status', ['tenant' => $tenant, 'company' => $company]) }}" class="mt-2" data-confirm="{{ $company->is_active ? 'Deactivate' : 'Activate' }} this company profile?">
                        @csrf
                        <input type="hidden" name="is_active" value="{{ $company->is_active ? '0' : '1' }}">
                        <button type="submit" class="btn btn-sm {{ $company->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                            {{ $company->is_active ? 'Deactivate company' : 'Activate company' }}
                        </button>
                    </form>
                </div>
            @empty
                <p class="text-body-secondary">No company profile is linked to this tenant yet.</p>
            @endforelse
        </div></div>
    </div>
</div>

@foreach ($tenant->companies as $company)
    @php
        $headOffice = $company->branches->firstWhere('branch_type', 'head_office');
    @endphp
    <section class="card erp-card mb-4" aria-labelledby="company-hierarchy-{{ $company->id }}">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 id="company-hierarchy-{{ $company->id }}" class="h5 mb-1">{{ $company->name }}</h2>
                <div class="small text-body-secondary">Company <code>{{ $company->company_code }}</code></div>
            </div>
            <span class="badge text-bg-primary">Tenant → Company</span>
        </div>
        <div class="card-body">
            @if (! $headOffice)
                <div class="alert alert-warning">Create this company’s Head Office before adding branches or warehouses.</div>
                <h3 class="h6">Step 3 · Head Office Profile</h3>
                <form method="POST" action="{{ route('platform.tenants.companies.head-office.store', ['tenant' => $tenant, 'company' => $company]) }}" class="row g-3 mb-3" data-loading-form>
                    @csrf
                    <div class="col-md-4">
                        <label for="head-office-code-{{ $company->id }}" class="form-label">Head Office code <span class="text-danger">*</span></label>
                        <input id="head-office-code-{{ $company->id }}" name="branch_code" class="form-control @error('branch_code') is-invalid @enderror" value="{{ old('branch_code') }}" maxlength="24" required>
                        @error('branch_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label for="head-office-name-{{ $company->id }}" class="form-label">Head Office name <span class="text-danger">*</span></label>
                        <input id="head-office-name-{{ $company->id }}" name="branch_name" class="form-control @error('branch_name') is-invalid @enderror" value="{{ old('branch_name', $company->name.' Head Office') }}" maxlength="160" required>
                        @error('branch_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="head-office-email-{{ $company->id }}" class="form-label">Email</label>
                        <input id="head-office-email-{{ $company->id }}" name="email" type="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $company->email) }}">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="head-office-phone-{{ $company->id }}" class="form-label">Contact number</label>
                        <input id="head-office-phone-{{ $company->id }}" name="contact_number" class="form-control @error('contact_number') is-invalid @enderror" value="{{ old('contact_number', $company->telephone) }}" maxlength="40">
                        @error('contact_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="head-office-address-{{ $company->id }}" class="form-label">Address</label>
                        <textarea id="head-office-address-{{ $company->id }}" name="address" rows="2" class="form-control @error('address') is-invalid @enderror" maxlength="5000">{{ old('address', $company->address) }}</textarea>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">Create Head Office</button></div>
                </form>
            @else
                <div class="border-start border-3 border-primary ps-3 mb-4">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <span class="small text-body-secondary">Head Office</span>
                            <h3 class="h6 mb-1">{{ $headOffice->branch_name }}</h3>
                            <div class="small text-body-secondary"><code>{{ $headOffice->branch_code }}</code> · {{ $headOffice->address ?: 'Address not provided' }}</div>
                        </div>
                        <span class="badge text-bg-info align-self-start">Head Office</span>
                    </div>
                    <div class="mt-3">
                        <div class="small fw-semibold mb-2">Head Office warehouses</div>
                        @forelse ($headOffice->warehouses as $warehouse)
                            <div class="small mb-1">↳ {{ $warehouse->warehouse_name }} <code>{{ $warehouse->warehouse_code }}</code></div>
                        @empty
                            <div class="small text-body-secondary mb-2">No warehouses yet.</div>
                        @endforelse
                        <form method="POST" action="{{ route('platform.tenants.companies.branches.warehouses.store', ['tenant' => $tenant, 'company' => $company, 'branch' => $headOffice]) }}" class="row g-2 mt-2" data-loading-form>
                            @csrf
                            <div class="col-md-4">
                                <label for="warehouse-code-{{ $headOffice->id }}" class="form-label small">Warehouse code</label>
                                <input id="warehouse-code-{{ $headOffice->id }}" name="warehouse_code" class="form-control form-control-sm @error('warehouse_code') is-invalid @enderror" value="{{ old('warehouse_code') }}" maxlength="24" required>
                                @error('warehouse_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="warehouse-name-{{ $headOffice->id }}" class="form-label small">Warehouse name</label>
                                <input id="warehouse-name-{{ $headOffice->id }}" name="warehouse_name" class="form-control form-control-sm @error('warehouse_name') is-invalid @enderror" value="{{ old('warehouse_name') }}" maxlength="160" required>
                                @error('warehouse_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100" type="submit">Add warehouse</button></div>
                        </form>
                    </div>
                </div>

                <h3 class="h6">Branches and warehouses</h3>
                <div class="list-group mb-4">
                    @foreach ($company->branches->where('branch_type', '!=', 'head_office') as $branch)
                        <div class="list-group-item">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $branch->branch_name }}</div>
                                    <div class="small text-body-secondary"><code>{{ $branch->branch_code }}</code> · {{ \App\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type }}</div>
                                </div>
                                <span class="badge {{ $branch->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $branch->is_active ? 'Active' : 'Inactive' }}</span>
                            </div>
                            <div class="mt-3 ms-md-3 border-start ps-3">
                                <div class="small fw-semibold mb-2">Warehouses</div>
                                @forelse ($branch->warehouses as $warehouse)
                                    <div class="small mb-1">↳ {{ $warehouse->warehouse_name }} <code>{{ $warehouse->warehouse_code }}</code></div>
                                @empty
                                    <div class="small text-body-secondary mb-2">No warehouses yet.</div>
                                @endforelse
                                <form method="POST" action="{{ route('platform.tenants.companies.branches.warehouses.store', ['tenant' => $tenant, 'company' => $company, 'branch' => $branch]) }}" class="row g-2 mt-2" data-loading-form>
                                    @csrf
                                    <div class="col-md-4">
                                        <label for="warehouse-code-{{ $branch->id }}" class="form-label small">Warehouse code</label>
                                        <input id="warehouse-code-{{ $branch->id }}" name="warehouse_code" class="form-control form-control-sm @error('warehouse_code') is-invalid @enderror" value="{{ old('warehouse_code') }}" maxlength="24" required>
                                        @error('warehouse_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="warehouse-name-{{ $branch->id }}" class="form-label small">Warehouse name</label>
                                        <input id="warehouse-name-{{ $branch->id }}" name="warehouse_name" class="form-control form-control-sm @error('warehouse_name') is-invalid @enderror" value="{{ old('warehouse_name') }}" maxlength="160" required>
                                        @error('warehouse_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100" type="submit">Add warehouse</button></div>
                                </form>
                            </div>
                        </div>
                    @endforeach
                    <div class="list-group-item bg-body-tertiary">
                        <h4 class="h6">Add branch</h4>
                        <form method="POST" action="{{ route('platform.tenants.companies.branches.store', ['tenant' => $tenant, 'company' => $company]) }}" class="row g-2" data-loading-form>
                            @csrf
                            <div class="col-md-3">
                                <label for="branch-code-{{ $company->id }}" class="form-label small">Branch code</label>
                                <input id="branch-code-{{ $company->id }}" name="branch_code" class="form-control form-control-sm @error('branch_code') is-invalid @enderror" value="{{ old('branch_code') }}" maxlength="24" required>
                                @error('branch_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-5">
                                <label for="branch-name-{{ $company->id }}" class="form-label small">Branch name</label>
                                <input id="branch-name-{{ $company->id }}" name="branch_name" class="form-control form-control-sm @error('branch_name') is-invalid @enderror" value="{{ old('branch_name') }}" maxlength="160" required>
                                @error('branch_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-2">
                                <label for="branch-type-{{ $company->id }}" class="form-label small">Type</label>
                                <select id="branch-type-{{ $company->id }}" name="branch_type" class="form-select form-select-sm @error('branch_type') is-invalid @enderror" required>
                                    @foreach (\App\Models\Branch::TYPES as $type => $label)
                                        @continue($type === 'head_office')
                                        <option value="{{ $type }}" @selected(old('branch_type') === $type)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('branch_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100" type="submit">Add branch</button></div>
                            <div class="col-md-6">
                                <label for="new-branch-email-{{ $company->id }}" class="form-label small">Email</label>
                                <input id="new-branch-email-{{ $company->id }}" name="email" type="email" class="form-control form-control-sm @error('email') is-invalid @enderror" value="{{ old('email') }}">
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="new-branch-phone-{{ $company->id }}" class="form-label small">Contact number</label>
                                <input id="new-branch-phone-{{ $company->id }}" name="contact_number" class="form-control form-control-sm @error('contact_number') is-invalid @enderror" value="{{ old('contact_number') }}" maxlength="40">
                                @error('contact_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endforeach

@if ($tenant->companies->isEmpty())
    <div class="card erp-card">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Step 2 · Company Profile</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('platform.tenants.companies.store', $tenant) }}" enctype="multipart/form-data" class="row g-3" data-loading-form>
                @csrf
                <div class="col-md-4">
                    <label for="company_code" class="form-label">Company code <span class="text-danger">*</span></label>
                    <input id="company_code" name="company_code" value="{{ old('company_code') }}" class="form-control @error('company_code') is-invalid @enderror" maxlength="24" required>
                    @error('company_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label for="company_name" class="form-label">Company name <span class="text-danger">*</span></label>
                    <input id="company_name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" maxlength="160" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="company_email" class="form-label">Company email</label>
                    <input id="company_email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="telephone" class="form-label">Telephone</label>
                    <input id="telephone" name="telephone" value="{{ old('telephone') }}" class="form-control @error('telephone') is-invalid @enderror" maxlength="40">
                    @error('telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="registration_number" class="form-label">Registration number</label>
                    <input id="registration_number" name="registration_number" value="{{ old('registration_number') }}" class="form-control @error('registration_number') is-invalid @enderror" maxlength="100">
                    @error('registration_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vat_registration_number" class="form-label">VAT registration number</label>
                    <input id="vat_registration_number" name="vat_registration_number" value="{{ old('vat_registration_number') }}" class="form-control @error('vat_registration_number') is-invalid @enderror" maxlength="100">
                    @error('vat_registration_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="website" class="form-label">Website</label>
                    <input id="website" name="website" type="url" value="{{ old('website') }}" class="form-control @error('website') is-invalid @enderror" maxlength="255">
                    @error('website')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="currency_code" class="form-label">Currency code</label>
                    <input id="currency_code" name="currency_code" value="{{ old('currency_code') }}" class="form-control @error('currency_code') is-invalid @enderror" maxlength="3" placeholder="USD">
                    @error('currency_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="company_logo" class="form-label">Company logo</label>
                    <input id="company_logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" class="form-control @error('logo') is-invalid @enderror">
                    <div class="form-text">JPEG, PNG, or WebP; maximum 2 MB.</div>
                    @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="address" class="form-label">Address</label>
                    <textarea id="address" name="address" rows="3" class="form-control @error('address') is-invalid @enderror" maxlength="5000">{{ old('address') }}</textarea>
                    @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12"><div class="alert alert-info mb-0">This links the company to this tenant only. No Company Owner or tenant membership will be created.</div></div>
                <div class="col-12"><x-ui.button type="submit" :loading="true">Create Company Profile</x-ui.button></div>
            </form>
        </div>
    </div>
@endif

@if ($company && $company->headOffice()->exists())
    <section class="card erp-card mb-4" aria-labelledby="owner-onboarding-heading">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 id="owner-onboarding-heading" class="h5 mb-1">Step 4 · Initial Company Owner</h2>
                <p class="small text-body-secondary mb-0">The Owner is a tenant role—not a Platform role. Account activation uses the existing secure invitation flow.</p>
            </div>
            @if ($activeOwner)
                <span class="badge text-bg-success">Active</span>
            @elseif ($ownerInvitation && ! $ownerInvitation->revoked_at && $ownerInvitation->expires_at->isFuture())
                <span class="badge text-bg-warning">Invitation pending</span>
            @endif
        </div>
        <div class="card-body">
            @if ($activeOwner)
                <p class="mb-0"><strong>{{ $activeOwner->name }}</strong> · {{ $activeOwner->email }} has accepted the Company Owner role.</p>
            @else
                @if ($ownerInvitation)
                    <div class="alert alert-info">
                        Most recent Owner invitation: <strong>{{ $ownerInvitation->email }}</strong>
                        @if ($ownerInvitation->accepted_at)
                            · accepted {{ $ownerInvitation->accepted_at->format('M j, Y H:i') }}
                        @elseif ($ownerInvitation->revoked_at)
                            · revoked {{ $ownerInvitation->revoked_at->format('M j, Y H:i') }}
                        @elseif ($ownerInvitation->expires_at->isPast())
                            · expired {{ $ownerInvitation->expires_at->format('M j, Y H:i') }}
                        @else
                            · expires {{ $ownerInvitation->expires_at->format('M j, Y H:i') }}
                        @endif
                    </div>
                @endif
                @if (session('owner_invitation_url'))
                    <div class="alert alert-primary">
                        <div class="fw-semibold mb-2">One-time Company Owner invitation link</div>
                        <div class="input-group mb-2">
                            <input id="owner-invitation-url" class="form-control font-monospace" value="{{ session('owner_invitation_url') }}" readonly>
                            <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('owner-invitation-url').value)">Copy link</button>
                        </div>
                        <div class="small">Expires {{ \Illuminate\Support\Carbon::parse(session('owner_invitation_expires_at'))->toDayDateTimeString() }}</div>
                        <div class="small text-danger fw-semibold mt-1">This link can only be used once and is shown only after creation.</div>
                    </div>
                @endif
                <form method="POST" action="{{ route('platform.tenants.owner.store', $tenant) }}" class="row g-3" data-loading-form>
                    @csrf
                    <div class="col-md-6">
                        <label for="owner_name" class="form-label">Company Owner name <span class="text-danger">*</span></label>
                        <input id="owner_name" name="name" value="{{ old('name', $ownerInvitation?->user?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="160" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="owner_email" class="form-label">Company Owner email <span class="text-danger">*</span></label>
                        <input id="owner_email" name="email" type="email" value="{{ old('email', $ownerInvitation?->email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="255" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <div class="alert alert-warning mb-0">The invitation creates an inactive tenant membership. Company Owner access is assigned only after the invitee accepts the secure link and sets a password.</div>
                    </div>
                    @if ($ownerInvitation && ! $ownerInvitation->accepted_at && ! $ownerInvitation->revoked_at)
                        <div class="col-12 d-flex gap-2">
                            <button class="btn btn-primary" type="submit">Generate replacement link</button>
                        </div>
                    @else
                        <div class="col-12"><button class="btn btn-primary" type="submit">Invite Company Owner</button></div>
                    @endif
                </form>
                @if ($ownerInvitation && ! $ownerInvitation->accepted_at && ! $ownerInvitation->revoked_at)
                    <form class="mt-2" method="POST" action="{{ route('platform.tenants.owner.revoke', [$tenant, $ownerInvitation]) }}" data-confirm="Revoke this pending Company Owner invitation?">
                        @csrf
                        <button class="btn btn-outline-danger" type="submit">Revoke invitation</button>
                    </form>
                @endif
            @endif
        </div>
    </section>
@endif

<section class="card erp-card mb-4" aria-labelledby="onboarding-review-heading">
    <div class="card-header bg-white"><h2 id="onboarding-review-heading" class="h5 mb-0">Step 5 · Review and complete</h2></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="small text-body-secondary">Tenant</div>
                <div class="fw-semibold">{{ $tenant->name }} <code>{{ $tenant->slug }}</code></div>
            </div>
            <div class="col-md-6">
                <div class="small text-body-secondary">Company profile</div>
                <div class="fw-semibold">{{ $company?->name ?? 'Not created' }}</div>
            </div>
            <div class="col-md-6">
                <div class="small text-body-secondary">Head Office</div>
                <div class="fw-semibold">{{ $company?->headOffice()->first()?->branch_name ?? 'Not created' }}</div>
            </div>
            <div class="col-md-6">
                <div class="small text-body-secondary">Company Owner</div>
                <div class="fw-semibold">
                    @if ($activeOwner)
                        {{ $activeOwner->name }} · Active
                    @elseif ($ownerInvitation && ! $ownerInvitation->revoked_at && $ownerInvitation->expires_at->isFuture())
                        Invitation sent to {{ $ownerInvitation->email }} · Awaiting acceptance
                    @else
                        Not invited
                    @endif
                </div>
            </div>
        </div>
        @if ($activeOwner)
            <div class="alert alert-success mt-3 mb-0">Onboarding is complete. The Company Owner can sign in at <a href="{{ route('login') }}">/login</a> and will be routed to the authorized tenant workspace.</div>
        @elseif ($ownerInvitation && ! $ownerInvitation->revoked_at && $ownerInvitation->expires_at->isFuture())
            <div class="alert alert-info mt-3 mb-0">Platform setup is complete. The Owner invitation must be accepted before the Company Owner can access the workspace.</div>
        @else
            <div class="alert alert-secondary mt-3 mb-0">Complete the missing steps above. No sample or tenant-owner account is created automatically.</div>
        @endif
    </div>
</section>
@endsection
