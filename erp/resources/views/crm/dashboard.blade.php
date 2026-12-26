@extends('layouts.app')
@section('title','CRM Dashboard')
@section('content')
<x-ui.page-header title="CRM Dashboard" subtitle="Tenant and company scoped customer intelligence." />
<div class="row g-3 mb-4">
  @foreach(['Total customers'=>$totalCustomers,'Active customers'=>$activeCustomers,'Inactive customers'=>$inactiveCustomers,'New in 30 days'=>$newCustomers,'Pending follow-ups'=>$pendingFollowups,'Overdue follow-ups'=>$overdueFollowups,'Pending credit reviews'=>$pendingCreditReviews] as $label=>$value)
    <div class="col-6 col-xl"><div class="card erp-card h-100"><div class="card-body"><div class="small text-body-secondary">{{ $label }}</div><div class="fs-3 fw-semibold">{{ $value }}</div></div></div></div>
  @endforeach
</div>
<div class="row g-3">
 <div class="col-lg-6"><div class="card erp-card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Recent customers</h2></div><div class="list-group list-group-flush">@forelse($recentCustomers as $customer)<a class="list-group-item list-group-item-action" href="{{ route('crm.customers.show',$customer) }}"><strong>{{ $customer->name }}</strong><span class="float-end small text-body-secondary">{{ $customer->customer_code }}</span></a>@empty<div class="p-3 text-body-secondary">No customers yet.</div>@endforelse</div></div></div>
 <div class="col-lg-6"><div class="card erp-card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Upcoming follow-ups</h2></div><div class="list-group list-group-flush">@forelse($upcomingFollowups as $followup)<div class="list-group-item"><strong>{{ $followup->subject }}</strong><div class="small text-body-secondary">{{ $followup->scheduled_at->format('M j, Y H:i') }}</div></div>@empty<div class="p-3 text-body-secondary">No upcoming follow-ups.</div>@endforelse</div></div></div>
 <div class="col-lg-6"><div class="card erp-card h-100"><div class="card-header bg-white"><h2 class="h6 mb-0">Customer category distribution</h2></div><div class="list-group list-group-flush">@forelse($categoryDistribution as $category)<div class="list-group-item d-flex justify-content-between"><span>{{ $category->category?->name ?: 'Uncategorized' }}</span><strong>{{ $category->aggregate }}</strong></div>@empty<div class="p-3 text-body-secondary">No categorized customers.</div>@endforelse</div></div></div>
</div>
@endsection
