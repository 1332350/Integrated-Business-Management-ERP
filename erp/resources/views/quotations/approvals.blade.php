@extends('layouts.app')
@section('title','Pending Quotation Approvals')
@section('content')
<x-ui.page-header title="Pending quotation approvals" subtitle="Only authorized approvers can make decisions."/>
<x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Branch</th><th>Value</th><th>Submitted</th><th></th></tr></thead><tbody>
@forelse($quotations as $quotation)<tr><td><code>{{ $quotation->quotation_number }}</code></td><td>{{ $quotation->customer->name }}</td><td>{{ $quotation->branch?->branch_name ?: 'Company-wide' }}</td><td>{{ number_format((float)$quotation->grand_total,2) }} {{ $quotation->currency }}</td><td>{{ $quotation->issued_at?->format('M j, Y H:i') ?: $quotation->updated_at->format('M j, Y H:i') }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('quotations.show',$quotation) }}">Review</a></td></tr>@empty<tr><td colspan="6" class="text-center text-body-secondary py-5">No quotations are pending approval.</td></tr>@endforelse
</tbody><x-slot:footer><x-ui.pagination :paginator="$quotations"/></x-slot:footer></x-ui.table>
@endsection
