@extends('layouts.app')
@section('title','Invoices')
@section('content')
<x-ui.page-header title="Tax invoices" subtitle="Direct and Sales Order invoices."/><x-slot:actions><a class="btn btn-primary" href="{{ route('invoices.create') }}">Create invoice</a></x-slot:actions>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Due date</th><th>Status</th><th>Total</th><th></th></tr></thead><tbody>@forelse($invoices as $invoice)<tr><td><code>{{ $invoice->invoice_number }}</code></td><td>{{ $invoice->customer->name }}</td><td>{{ $invoice->due_date->toDateString() }}</td><td>{{ str_replace('_',' ',ucfirst($invoice->status)) }}</td><td>{{ number_format((float)$invoice->grand_total,2) }} {{ $invoice->currency }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.show',$invoice) }}">Open</a></td></tr>@empty<tr><td colspan="6" class="text-center text-body-secondary py-5">No invoices found.</td></tr>@endforelse</tbody><x-slot:footer><x-ui.pagination :paginator="$invoices"/></x-slot:footer></x-ui.table>
@endsection
