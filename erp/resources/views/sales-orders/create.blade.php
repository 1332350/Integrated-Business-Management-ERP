@extends('layouts.app')
@section('title','Create Sales Order')
@section('content')
<x-ui.page-header title="Create direct Sales Order" subtitle="Manual lines; no inventory or stock reservation."/>
<form method="POST" action="{{ route('sales-orders.store') }}" class="card erp-card" x-data="{items:[{description:'',item_code:'',unit:'unit',quantity:1,unit_price:'0.0000',discount_type:'fixed',discount_value:'0',tax_code_id:''}],add(){this.items.push({description:'',item_code:'',unit:'unit',quantity:1,unit_price:'0.0000',discount_type:'fixed',discount_value:'0',tax_code_id:''})}}">
@csrf
<div class="card-body row g-3">
<div class="col-md-4"><label class="form-label">Customer *</label><select name="customer_id" class="form-select" required><option value="">Select customer</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->customer_code }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Order date *</label><input name="order_date" type="date" value="{{ old('order_date',now()->toDateString()) }}" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">Requested delivery date</label><input name="requested_delivery_date" type="date" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Expected delivery date</label><input name="expected_delivery_date" type="date" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Currency *</label><input name="currency" value="{{ old('currency',$company->currency_code ?: 'USD') }}" class="form-control" maxlength="3" required></div>
<div class="col-md-3"><label class="form-label">Exchange rate *</label><input name="exchange_rate" type="number" min="0.00000001" step="0.00000001" value="1" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">No branch override</option>@foreach($company->branches()->where('is_active',true)->get() as $branch)<option value="{{ $branch->id }}" @selected($activeBranch && $activeBranch->id==$branch->id)>{{ $branch->branch_name }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Customer reference</label><input name="customer_reference" class="form-control"></div>
<div class="col-md-8"><label class="form-label">Subject</label><input name="subject" class="form-control"></div>
<div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control"></textarea></div>
<div class="col-md-3"><label class="form-label">Billing address ID</label><input name="billing_address_id" type="number" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Delivery address ID</label><input name="delivery_address_id" type="number" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Contact ID</label><input name="contact_id" type="number" class="form-control"></div>
<div class="col-md-3"><label class="form-label">Document discount type</label><select name="document_discount_type" class="form-select"><option value="fixed">Fixed</option><option value="percent">Percent</option></select></div>
<div class="col-md-3"><label class="form-label">Document discount</label><input name="discount_amount" type="number" min="0" step="0.0001" value="0" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Payment terms</label><textarea name="payment_terms" rows="2" class="form-control"></textarea></div>
<div class="col-md-4"><label class="form-label">Delivery terms</label><textarea name="delivery_terms" rows="2" class="form-control"></textarea></div>
<div class="col-md-4"><label class="form-label">Delivery instructions</label><textarea name="delivery_instructions" rows="2" class="form-control"></textarea></div>
<div class="col-md-6"><label class="form-label">Internal notes</label><textarea name="internal_notes" rows="2" class="form-control"></textarea></div>
<div class="col-md-6"><label class="form-label">Customer-facing notes</label><textarea name="customer_notes" rows="2" class="form-control"></textarea></div>
<div class="col-12"><h2 class="h5">Line items</h2><template x-for="(item,index) in items" :key="index"><div class="border rounded p-3 mb-2 row g-2">
<div class="col-md-3"><input :name="'items['+index+'][description]'" x-model="item.description" class="form-control" placeholder="Description" required></div><div class="col-md-2"><input :name="'items['+index+'][item_code]'" x-model="item.item_code" class="form-control" placeholder="Item code"></div><div class="col-md-1"><input :name="'items['+index+'][unit]'" x-model="item.unit" class="form-control" required></div><div class="col-md-1"><input :name="'items['+index+'][quantity]'" x-model="item.quantity" type="number" min="0.0001" step="0.0001" class="form-control" required></div><div class="col-md-2"><input :name="'items['+index+'][unit_price]'" x-model="item.unit_price" type="number" min="0" step="0.0001" class="form-control" required></div><div class="col-md-1"><select :name="'items['+index+'][discount_type]'" x-model="item.discount_type" class="form-select"><option value="fixed">Fixed</option><option value="percent">%</option></select></div><div class="col-md-1"><input :name="'items['+index+'][discount_value]'" x-model="item.discount_value" type="number" min="0" step="0.0001" class="form-control"></div><div class="col-md-1"><button type="button" class="btn btn-outline-danger w-100" @click="items.splice(index,1)" :disabled="items.length===1">X</button></div><div class="col-md-3"><select :name="'items['+index+'][tax_code_id]'" x-model="item.tax_code_id" class="form-select"><option value="">Tax exempt</option>@foreach($taxes as $tax)<option value="{{ $tax->id }}">{{ $tax->code }} · {{ $tax->name }} ({{ $tax->rate }}%)</option>@endforeach</select></div>
</div></template><button type="button" class="btn btn-outline-primary" @click="add()">Add line</button></div>
</div>
<div class="card-footer bg-white d-flex justify-content-between"><a class="btn btn-outline-secondary" href="{{ route('sales-orders.index') }}">Cancel</a><button class="btn btn-primary">Create draft</button></div>
</form>
@endsection
