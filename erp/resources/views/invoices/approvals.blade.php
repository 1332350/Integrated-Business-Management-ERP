@extends('layouts.app')
@section('title','Pending Invoice Approvals')
@section('content')
<x-ui.page-header title="Pending invoice approvals" subtitle="Only authorized approvers can issue invoices."/>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Branch</th><th>Total</th><th></th></tr></thead><tbody>
@forelse($invoices as $invoice)<tr><td><code>{{ $invoice->invoice_number }}</code></td><td>{{ $invoice->customer->name }}</td><td>{{ $invoice->branch?->branch_name ?: 'Company-wide' }}</td><td>{{ number_format((float)$invoice->grand_total,2) }} {{ $invoice->currency }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.show',$invoice) }}">Review</a></td></tr>@empty<tr><td colspan="5" class="text-center text-body-secondary py-5">No invoices pending approval.</td></tr>@endforelse
</tbody><x-slot:footer><x-ui.pagination :paginator="$invoices"/></x-slot:footer></x-ui.table>
@endsection
