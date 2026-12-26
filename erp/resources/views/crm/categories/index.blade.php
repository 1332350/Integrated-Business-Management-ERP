@extends('layouts.app')
@section('title','Customer Categories')
@section('content')
<x-ui.page-header title="Customer categories" />
<div class="card erp-card mb-3"><div class="card-body"><form method="POST" action="{{ route('crm.categories.store') }}" class="row g-2">@csrf<div class="col-md-4"><input name="name" class="form-control" placeholder="Category name" required></div><div class="col-md-3"><input name="code" class="form-control" placeholder="Category code" required></div><div class="col-md-3"><select name="is_active" class="form-select"><option value="1">Active</option><option value="0">Inactive</option></select></div><div class="col-md-2"><button class="btn btn-primary w-100">Save</button></div></form></div></div>
<x-ui.table><thead><tr><th>Name</th><th>Code</th><th>Status</th></tr></thead><tbody>@forelse($categories as $category)<tr><td>{{ $category->name }}</td><td><code>{{ $category->code }}</code></td><td>{{ $category->is_active?'Active':'Inactive' }}</td></tr>@empty<tr><td colspan="3" class="text-center text-body-secondary py-5">No categories.</td></tr>@endforelse</tbody></x-ui.table>
@endsection
