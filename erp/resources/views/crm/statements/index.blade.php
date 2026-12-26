@extends('layouts.app')
@section('title','Customer Statements')
@section('content')
<x-ui.page-header title="Customer Statements" subtitle="Open a customer statement or credit summary." />
<div class="alert alert-info">Detailed financial transactions are available only from the implemented sales, invoice, payment and accounting modules. This page provides customer statement navigation and authorized credit summaries.</div>
<x-ui.table>
    <thead><tr><th>Customer</th><th>Credit limit</th><th>Payment terms</th><th>Status</th><th class="text-end">Action</th></tr></thead>
    <tbody>
    @forelse ($customers as $customer)
        <tr>
            <td><strong>{{ $customer->name }}</strong><small class="d-block text-body-secondary">{{ $customer->customer_code }}</small></td>
            <td>{{ number_format((float) ($customer->creditProfile?->credit_limit ?? $customer->credit_limit), 2) }} {{ $customer->currency_code }}</td>
            <td>{{ $customer->creditProfile?->payment_terms ?: '—' }}</td>
            <td>{{ ucfirst($customer->status) }}</td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('crm.statements.show', $customer) }}">Open statement</a></td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-body-secondary py-5">No active customers found.</td></tr>
    @endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$customers" /></x-slot:footer>
</x-ui.table>
@endsection
