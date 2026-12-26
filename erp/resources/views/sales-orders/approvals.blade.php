@extends('layouts.app')
@section('title','Pending Sales Order Approvals')
@section('content')
<x-ui.page-header title="Pending Sales Order approvals" subtitle="Authorized approvers only."/>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Branch</th><th>Total</th><th></th></tr></thead><tbody>@forelse($orders as $order)<tr><td><code>{{ $order->sales_order_number }}</code></td><td>{{ $order->customer->name }}</td><td>{{ $order->branch?->branch_name ?: 'Company-wide' }}</td><td>{{ number_format((float)$order->grand_total,2) }} {{ $order->currency }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('sales-orders.show',$order) }}">Review</a></td></tr>@empty<tr><td colspan="5" class="text-center text-body-secondary py-5">No pending Sales Orders.</td></tr>@endforelse</tbody><x-slot:footer><x-ui.pagination :paginator="$orders"/></x-slot:footer></x-ui.table>
@endsection
