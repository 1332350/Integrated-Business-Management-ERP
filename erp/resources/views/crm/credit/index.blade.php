@extends('layouts.app')
@section('title','Credit Management')
@section('content')
<x-ui.page-header title="Credit Management" subtitle="Review customer credit limits and pending credit change requests." />
<x-ui.table>
    <thead><tr><th>Customer</th><th>Credit limit</th><th>Status</th><th>Payment terms</th><th class="text-end">Action</th></tr></thead>
    <tbody>
    @forelse ($customers as $customer)
        <tr>
            <td><strong>{{ $customer->name }}</strong><small class="d-block text-body-secondary">{{ $customer->customer_code }}</small></td>
            <td>{{ number_format((float) ($customer->creditProfile?->credit_limit ?? $customer->credit_limit), 2) }} {{ $customer->currency_code }}</td>
            <td>{{ ucfirst($customer->creditProfile?->status ?? 'approved') }}</td>
            <td>{{ $customer->creditProfile?->payment_terms ?: '—' }}</td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('crm.credit.show', $customer) }}">Manage credit</a></td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-body-secondary py-5">No customers require credit review.</td></tr>
    @endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$customers" /></x-slot:footer>
</x-ui.table>
@endsection
