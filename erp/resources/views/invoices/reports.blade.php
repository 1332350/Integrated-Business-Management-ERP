@extends('layouts.app')
@section('title','Invoice Reports')
@section('content')
<x-ui.page-header title="Invoice reports" subtitle="Invoice register and customer billing history."/>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Invoice date</th><th>Due date</th><th>Status</th><th>Total</th></tr></thead><tbody>@forelse($invoices as $invoice)<tr><td>{{ $invoice->invoice_number }}</td><td>{{ $invoice->customer->name }}</td><td>{{ $invoice->invoice_date->toDateString() }}</td><td>{{ $invoice->due_date->toDateString() }}</td><td>{{ str_replace('_',' ',ucfirst($invoice->status)) }}</td><td>{{ number_format((float)$invoice->grand_total,2) }} {{ $invoice->currency }}</td></tr>@empty<tr><td colspan="6" class="text-center text-body-secondary py-5">No report data.</td></tr>@endforelse</tbody><x-slot:footer><x-ui.pagination :paginator="$invoices"/></x-slot:footer></x-ui.table>
@endsection
