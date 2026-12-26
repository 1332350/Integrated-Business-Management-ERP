@extends('layouts.app')
@section('title','Record Payment')
@section('content')
<x-ui.page-header title="Record customer payment"/>
<form method="POST" action="{{ route('payments.store') }}" class="card erp-card"
      x-data="{rows:[{invoice_id:'',amount:''}],add(){this.rows.push({invoice_id:'',amount:''})},get allocationTotal(){return this.rows.reduce((sum,row)=>sum+(parseFloat(row.amount)||0),0)},get remaining(){const payment=parseFloat(document.querySelector('[name=amount]')?.value||0);return payment-this.allocationTotal}}">
@csrf
<div class="card-body row g-3">
    <div class="col-md-4"><label class="form-label">Customer *</label><select name="customer_id" class="form-select" required><option value="">Select customer</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label">Payment date *</label><input name="payment_date" type="date" value="{{ now()->toDateString() }}" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label">Method *</label><select name="method" class="form-select"><option value="cash">Cash</option><option value="bank_transfer">Bank transfer</option><option value="cheque">Cheque</option><option value="card">Card</option><option value="other">Other</option></select></div>
    <div class="col-md-2"><label class="form-label">Amount *</label><input name="amount" type="number" min="0.0001" step="0.0001" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label">Currency *</label><input name="currency" value="{{ $company->currency_code ?: 'USD' }}" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">Reference</label><input name="reference" class="form-control"></div>
    <div class="col-md-4"><label class="form-label">Bank reference</label><input name="bank_reference" class="form-control"></div>
    <div class="col-md-4"><label class="form-label">Notes</label><input name="notes" class="form-control"></div>
    <div class="col-12">
        <h2 class="h5">Invoice allocations</h2>
        <div class="small text-body-secondary mb-2">Remaining payment amount: <strong x-text="remaining.toFixed(4)">0.0000</strong>. Leave no row to record an unallocated advance.</div>
        <template x-for="(row,index) in rows" :key="index">
            <div class="row g-2 mb-2">
                <div class="col-md-7">
                    <select :name="'allocations['+index+'][invoice_id]'" x-model="row.invoice_id" class="form-select">
                        <option value="">Unallocated advance</option>
                        @foreach($invoices as $invoice)
                            @php($outstanding=(float)($invoice->issued_grand_total ?? $invoice->grand_total)-(float)$invoice->total_credited)
                            <option value="{{ $invoice->id }}">{{ $invoice->invoice_number }} · {{ $invoice->customer->name }} · Outstanding {{ number_format($outstanding,4) }} {{ $invoice->currency }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3"><input :name="'allocations['+index+'][amount]'" x-model="row.amount" type="number" step="0.0001" min="0.0001" class="form-control" placeholder="Amount"></div>
                <div class="col-md-2"><button type="button" class="btn btn-outline-danger w-100" @click="rows.splice(index,1)" :disabled="rows.length===1">Remove</button></div>
            </div>
        </template>
        <button type="button" class="btn btn-outline-primary" @click="add()">Add invoice allocation</button>
        <div class="mt-2 small">Allocated total: <strong x-text="allocationTotal.toFixed(4)">0.0000</strong></div>
    </div>
</div>
<div class="card-footer bg-white d-flex justify-content-between"><a class="btn btn-outline-secondary" href="{{ route('payments.index') }}">Cancel</a><button class="btn btn-primary" :disabled="remaining < -0.0001">Record payment</button></div>
</form>
@endsection
