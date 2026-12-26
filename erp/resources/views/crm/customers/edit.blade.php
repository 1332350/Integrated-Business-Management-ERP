@extends('layouts.app')
@section('title','Edit customer')
@section('content')
<x-ui.page-header :title="'Edit '.$customer->name" />
<form method="POST" action="{{ route('crm.customers.update',$customer) }}" class="card erp-card">@csrf @method('PUT')
<div class="card-body row g-3">
<div class="col-md-3"><label class="form-label">Customer code *</label><input name="customer_code" value="{{ old('customer_code',$customer->customer_code) }}" class="form-control" maxlength="24" required></div>
<div class="col-md-3"><label class="form-label">Customer type *</label><select name="customer_type" class="form-select" required>@foreach(['individual'=>'Individual','sole_proprietorship'=>'Sole Proprietorship','partnership'=>'Partnership','private_limited'=>'Private Limited','public_limited'=>'Public Limited','government'=>'Government Organization','other'=>'Other Organization'] as $value=>$label)<option value="{{ $value }}" @selected(old('customer_type',$customer->customer_type)===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Name *</label><input name="name" value="{{ old('name',$customer->name) }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Display name</label><input name="display_name" value="{{ old('display_name',$customer->display_name) }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Legal name</label><input name="legal_name" value="{{ old('legal_name',$customer->legal_name) }}" class="form-control" maxlength="160"></div>
<div class="col-md-4"><label class="form-label">Email</label><input name="email" type="email" value="{{ old('email',$customer->email) }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Mobile</label><input name="mobile" value="{{ old('mobile',$customer->mobile) }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Telephone</label><input name="telephone" value="{{ old('telephone',$customer->telephone) }}" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Category</label><select name="category_id" class="form-select"><option value="">None</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$customer->category_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">None</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id',$customer->branch_id)==$branch->id)>{{ $branch->branch_name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Currency</label><input name="currency_code" value="{{ old('currency_code',$customer->currency_code) }}" class="form-control" maxlength="3"></div>
<div class="col-md-3"><label class="form-label">Credit limit *</label><input name="credit_limit" type="number" step="0.01" value="{{ old('credit_limit',$customer->credit_limit) }}" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">Payment terms</label><input name="payment_terms" value="{{ old('payment_terms',$customer->payment_terms) }}" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Identification number</label><input name="identification_number" value="{{ old('identification_number',$customer->identification_number) }}" class="form-control" maxlength="100"></div>
<div class="col-md-4"><label class="form-label">VAT registration number</label><input name="tax_registration_number" value="{{ old('tax_registration_number',$customer->tax_registration_number) }}" class="form-control" maxlength="100"></div>
<div class="col-md-4"><label class="form-label">Credit period (days)</label><input name="credit_period_days" type="number" min="0" max="3650" value="{{ old('credit_period_days',$customer->credit_period_days) }}" class="form-control"></div>
<div class="col-md-4 d-flex align-items-end"><div class="form-check form-switch mb-2"><input type="hidden" name="credit_eligible" value="0"><input id="credit_eligible" name="credit_eligible" value="1" type="checkbox" class="form-check-input" @checked(old('credit_eligible',$customer->credit_eligible))><label for="credit_eligible" class="form-check-label">Credit eligible</label></div></div>
<div class="col-md-4"><label class="form-label">Status *</label><select name="status" class="form-select">@foreach(['active','inactive','archived'] as $status)<option value="{{ $status }}" @selected(old('status',$customer->status)===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control" rows="3">{{ old('remarks',$customer->remarks) }}</textarea></div>
<div class="col-12"><button class="btn btn-primary">Save changes</button><a class="btn btn-outline-secondary" href="{{ route('crm.customers.show',$customer) }}">Cancel</a></div>
</div></form>
@endsection
