@extends('layouts.app')
@section('title','Edit quotation')
@section('content')
<x-ui.page-header :title="'Edit '.$quotation->quotation_number"/>
<form method="POST" action="{{ route('quotations.update',$quotation) }}" class="card erp-card">
@csrf @method('PUT')
<div class="card-body row g-3">
<div class="col-md-4"><label class="form-label">Customer</label><select name="customer_id" class="form-select" required>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected($customer->id==$quotation->customer_id)>{{ $customer->name }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Quotation date</label><input name="quotation_date" type="date" value="{{ old('quotation_date',$quotation->quotation_date->toDateString()) }}" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">Valid until</label><input name="valid_until" type="date" value="{{ old('valid_until',$quotation->valid_until->toDateString()) }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Currency</label><input name="currency" value="{{ old('currency',$quotation->currency) }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Exchange rate</label><input name="exchange_rate" type="number" step="0.00000001" value="{{ old('exchange_rate',$quotation->exchange_rate) }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">No branch override</option>@foreach($company->branches()->where('is_active',true)->get() as $branch)<option value="{{ $branch->id }}" @selected($branch->id==$quotation->branch_id)>{{ $branch->branch_name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Reference</label><input name="reference_number" value="{{ old('reference_number',$quotation->reference_number) }}" class="form-control"></div>
<div class="col-md-6"><label class="form-label">Subject</label><input name="subject" value="{{ old('subject',$quotation->subject) }}" class="form-control"></div>
<div class="col-md-6"><label class="form-label">Document discount</label><input name="discount_amount" type="number" min="0" step="0.0001" value="{{ old('discount_amount',$quotation->discount_amount) }}" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Discount type</label><select name="document_discount_type" class="form-select"><option value="fixed" @selected($quotation->document_discount_type==='fixed')>Fixed</option><option value="percent" @selected($quotation->document_discount_type==='percent')>Percent</option></select></div>
<div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3">{{ old('description',$quotation->description) }}</textarea></div>
<div class="col-md-6"><label class="form-label">Payment terms</label><textarea name="payment_terms" class="form-control" rows="3">{{ old('payment_terms',$quotation->payment_terms) }}</textarea></div>
<div class="col-md-6"><label class="form-label">Delivery terms</label><textarea name="delivery_terms" class="form-control" rows="3">{{ old('delivery_terms',$quotation->delivery_terms) }}</textarea></div>
<div class="col-md-6"><label class="form-label">Internal notes</label><textarea name="internal_notes" class="form-control" rows="2">{{ old('internal_notes',$quotation->internal_notes) }}</textarea></div>
<div class="col-md-6"><label class="form-label">Customer-facing notes</label><textarea name="customer_notes" class="form-control" rows="2">{{ old('customer_notes',$quotation->customer_notes) }}</textarea></div>
<div class="col-12"><h2 class="h5">Line items</h2>@foreach($quotation->items as $index=>$item)<div class="border rounded p-3 mb-2 row g-2">
<div class="col-md-3"><input name="items[{{ $index }}][description]" value="{{ $item->description }}" class="form-control" required></div><div class="col-md-2"><input name="items[{{ $index }}][item_code]" value="{{ $item->item_code }}" class="form-control"></div><div class="col-md-1"><input name="items[{{ $index }}][unit]" value="{{ $item->unit }}" class="form-control" required></div><div class="col-md-1"><input name="items[{{ $index }}][quantity]" type="number" step="0.0001" value="{{ $item->quantity }}" class="form-control" required></div><div class="col-md-2"><input name="items[{{ $index }}][unit_price]" type="number" step="0.0001" value="{{ $item->unit_price }}" class="form-control" required></div><div class="col-md-1"><select name="items[{{ $index }}][discount_type]" class="form-select"><option value="fixed" @selected($item->discount_type==='fixed')>Fixed</option><option value="percent" @selected($item->discount_type==='percent')>%</option></select></div><div class="col-md-1"><input name="items[{{ $index }}][discount_value]" type="number" step="0.0001" value="{{ $item->discount_value }}" class="form-control"></div><div class="col-md-3"><select name="items[{{ $index }}][tax_code_id]" class="form-select"><option value="">Tax exempt</option>@foreach($taxes as $tax)<option value="{{ $tax->id }}" @selected($item->tax_code_id==$tax->id)>{{ $tax->code }} · {{ $tax->name }}</option>@endforeach</select></div>
</div>@endforeach</div>
</div><div class="card-footer bg-white d-flex justify-content-between"><a class="btn btn-outline-secondary" href="{{ route('quotations.show',$quotation) }}">Cancel</a><button class="btn btn-primary">Save draft</button></div>
</form>
@endsection
