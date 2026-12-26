@extends('layouts.app')
@section('title','Add customer')
@section('content')
<x-ui.page-header title="Add customer" subtitle="Register a customer for the active tenant and company." />
<form method="POST" action="{{ route('crm.customers.store') }}" class="card erp-card">@csrf
<div class="card-body row g-3">
<div class="col-md-3"><label class="form-label">Customer code</label><input name="customer_code" value="{{ old('customer_code') }}" class="form-control @error('customer_code') is-invalid @enderror" maxlength="24" placeholder="Generated if blank">@error('customer_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
<div class="col-md-3"><label class="form-label">Customer type *</label><select name="customer_type" class="form-select" required><option value="">Select</option>@foreach(['individual'=>'Individual','sole_proprietorship'=>'Sole Proprietorship','partnership'=>'Partnership','private_limited'=>'Private Limited','public_limited'=>'Public Limited','government'=>'Government Organization','other'=>'Other Organization'] as $value=>$label)<option value="{{ $value }}" @selected(old('customer_type')==$value)>{{ $label }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Name *</label><input name="name" value="{{ old('name') }}" class="form-control" maxlength="160" required></div>
<div class="col-md-3"><label class="form-label">Display name</label><input name="display_name" value="{{ old('display_name') }}" class="form-control" maxlength="160"></div>
<div class="col-md-4"><label class="form-label">Legal name</label><input name="legal_name" value="{{ old('legal_name') }}" class="form-control" maxlength="160"></div>
<div class="col-md-4"><label class="form-label">Email</label><input name="email" type="email" value="{{ old('email') }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Mobile</label><input name="mobile" value="{{ old('mobile') }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Telephone</label><input name="telephone" value="{{ old('telephone') }}" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Category</label><select name="category_id" class="form-select"><option value="">None</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All / head office</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->branch_name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Currency</label><input name="currency_code" value="{{ old('currency_code','USD') }}" class="form-control" maxlength="3"></div>
<div class="col-md-3"><label class="form-label">Credit limit *</label><input name="credit_limit" type="number" step="0.01" min="0" value="{{ old('credit_limit','0') }}" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">Payment terms</label><input name="payment_terms" value="{{ old('payment_terms') }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Status *</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
<div class="col-md-4"><label class="form-label">Registration / tax number</label><input name="registration_number" value="{{ old('registration_number') }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Identification number</label><input name="identification_number" value="{{ old('identification_number') }}" class="form-control" maxlength="100"></div>
<div class="col-md-4"><label class="form-label">VAT registration number</label><input name="tax_registration_number" value="{{ old('tax_registration_number') }}" class="form-control" maxlength="100"></div>
<div class="col-md-4"><label class="form-label">Credit period (days)</label><input name="credit_period_days" type="number" min="0" max="3650" value="{{ old('credit_period_days','0') }}" class="form-control"></div>
<div class="col-md-4 d-flex align-items-end"><div class="form-check form-switch mb-2"><input type="hidden" name="credit_eligible" value="0"><input id="credit_eligible" name="credit_eligible" value="1" type="checkbox" class="form-check-input" @checked(old('credit_eligible',true))><label for="credit_eligible" class="form-check-label">Credit eligible</label></div></div>
<div class="col-12"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control" rows="3">{{ old('remarks') }}</textarea></div>
<div class="col-12"><button class="btn btn-primary">Create customer</button><a class="btn btn-outline-secondary" href="{{ route('crm.customers.index') }}">Cancel</a></div>
</div></form>
@endsection
