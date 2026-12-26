@extends('layouts.app')
@section('title','Customers')
@section('content')
<x-ui.page-header title="Customers" subtitle="Customer registration and 360-degree profiles.">
 <x-slot:actions><x-ui.button :href="route('crm.customers.create')">Add customer</x-ui.button></x-slot:actions>
</x-ui.page-header>
<form method="GET" class="card erp-card mb-3"><div class="card-body row g-2"><div class="col-md-5"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code, name or email"></div><div class="col-md-3"><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['active','inactive','archived'] as $status)<option value="{{ $status }}" @selected(request('status')==$status)>{{ ucfirst($status) }}</option>@endforeach</select></div><div class="col-md-3"><select name="category" class="form-select"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)request('category')===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></div><div class="col-md-1"><button class="btn btn-primary w-100">Go</button></div></div></form>
<x-ui.table><thead><tr><th>Code</th><th>Customer</th><th>Category</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody>
@forelse($customers as $customer)<tr><td><code>{{ $customer->customer_code }}</code></td><td><strong>{{ $customer->name }}</strong><small class="d-block text-body-secondary">{{ $customer->email ?: 'No email' }}</small></td><td>{{ $customer->category?->name ?: '—' }}</td><td><span class="badge text-bg-{{ $customer->status==='active'?'success':($customer->status==='archived'?'secondary':'warning') }}">{{ ucfirst($customer->status) }}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('crm.customers.show',$customer) }}">Open</a></td></tr>@empty<tr><td colspan="5" class="text-center text-body-secondary py-5">No customers found.</td></tr>@endforelse
</tbody><x-slot:footer><x-ui.pagination :paginator="$customers" /></x-slot:footer></x-ui.table>
@endsection
