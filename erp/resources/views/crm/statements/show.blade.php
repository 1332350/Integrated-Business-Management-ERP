@extends('layouts.app')
@section('title','Customer Statement')
@section('content')
<x-ui.page-header :title="'Statement · '.$customer->name" />
<div class="alert alert-info">No sales, invoice, payment or ledger module is currently implemented. This statement screen shows authorized customer credit and CRM status only; financial transactions must remain in their source modules.</div>
<div class="card erp-card"><div class="card-body"><div class="row g-3"><div class="col-md-4"><div class="small text-body-secondary">Credit limit</div><strong>{{ number_format((float)($customer->creditProfile?->credit_limit ?? 0),2) }}</strong></div><div class="col-md-4"><div class="small text-body-secondary">Payment terms</div><strong>{{ $customer->creditProfile?->payment_terms ?: 'Not configured' }}</strong></div><div class="col-md-4"><div class="small text-body-secondary">Status</div><strong>{{ ucfirst($customer->status) }}</strong></div></div></div></div>
@endsection
