@extends('layouts.app')
@section('title','Payments')
@section('content')
<x-ui.page-header title="Customer payments" subtitle="Payment allocation and reversal."/><x-slot:actions><a class="btn btn-primary" href="{{ route('payments.create') }}">Record payment</a></x-slot:actions>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>@forelse($payments as $payment)<tr><td><code>{{ $payment->payment_number }}</code></td><td>{{ $payment->customer->name }}</td><td>{{ $payment->payment_date->toDateString() }}</td><td>{{ str_replace('_',' ',ucfirst($payment->method)) }}</td><td>{{ number_format((float)$payment->amount,2) }} {{ $payment->currency }}</td><td>{{ ucfirst($payment->status) }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('payments.show',$payment) }}">Open</a></td></tr>@empty<tr><td colspan="7" class="text-center text-body-secondary py-5">No payments.</td></tr>@endforelse</tbody><x-slot:footer><x-ui.pagination :paginator="$payments"/></x-slot:footer></x-ui.table>
@endsection
