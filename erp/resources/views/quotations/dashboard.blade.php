@extends('layouts.app')
@section('title','Quotation Dashboard')
@section('content')
<x-ui.page-header title="Quotation dashboard" subtitle="Quotation pipeline and value summaries.">
<x-slot:actions><a class="btn btn-primary" href="{{ route('quotations.create') }}">Create quotation</a></x-slot:actions>
</x-ui.page-header>
<div class="row g-3 mb-4">
@foreach(['Draft'=>$draft_count,'Pending approval'=>$pending_approval_count,'Approved'=>$approved_count,'Sent'=>$sent_count,'Accepted'=>$accepted_count,'Rejected'=>$rejected_count,'Expired'=>$expired_count,'Cancelled'=>$cancelled_count] as $label=>$value)
<div class="col-6 col-xl-3"><div class="card erp-card h-100"><div class="card-body"><div class="small text-body-secondary">{{ $label }}</div><div class="fs-3 fw-semibold">{{ $value }}</div></div></div></div>
@endforeach
</div>
<div class="row g-3 mb-4"><div class="col-md-4"><div class="card erp-card"><div class="card-body"><div class="small text-body-secondary">Accepted quotation value</div><div class="fs-4 fw-semibold">{{ number_format((float)$value_total,2) }}</div></div></div></div><div class="col-md-4"><div class="card erp-card"><div class="card-body"><div class="small text-body-secondary">Acceptance rate</div><div class="fs-4 fw-semibold">{{ number_format((float)$acceptance_rate,2) }}%</div></div></div></div></div>
<div class="card erp-card"><div class="card-header bg-white fw-semibold">Recent quotations</div><x-ui.table><thead><tr><th>Number</th><th>Customer</th><th>Status</th><th>Total</th></tr></thead><tbody>@forelse($recent as $quotation)<tr><td><a href="{{ route('quotations.show',$quotation) }}">{{ $quotation->quotation_number }}</a></td><td>{{ $quotation->customer->name }}</td><td>{{ str_replace('_',' ',ucfirst($quotation->status)) }}</td><td>{{ number_format((float)$quotation->grand_total,2) }} {{ $quotation->currency }}</td></tr>@empty<tr><td colspan="4" class="text-center text-body-secondary py-4">No quotations.</td></tr>@endforelse</tbody></x-ui.table></div>
@endsection
