@extends('layouts.app')
@section('title','POS Receipt')
@section('content')
<div class="card erp-card mx-auto" style="max-width:420px"><div class="card-body text-center"><strong>POS Receipt</strong><div class="small">{{ $sale->pos_number }}</div><hr><dl class="row mb-0 text-start"><dt class="col-6">Terminal</dt><dd class="col-6">{{ $sale->terminal?->terminal_code }}</dd><dt class="col-6">Cashier</dt><dd class="col-6">{{ $sale->cashier_id }}</dd><dt class="col-6">Total</dt><dd class="col-6">{{ number_format((float)$sale->grand_total,2) }}</dd><dt class="col-6">Change</dt><dd class="col-6">{{ number_format((float)$sale->change_amount,2) }}</dd></dl><hr><button class="btn btn-primary" onclick="window.print()">Print</button></div></div>
@endsection
