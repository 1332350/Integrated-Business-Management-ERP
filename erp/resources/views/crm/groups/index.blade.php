@extends('layouts.app')
@section('title','Customer Groups')
@section('content')
<x-ui.page-header title="Customer groups" />
<div class="card erp-card mb-3"><div class="card-body"><form method="POST" action="{{ route('crm.groups.store') }}" class="row g-2">@csrf<div class="col-md-4"><input name="name" class="form-control" placeholder="Group name" required></div><div class="col-md-3"><input name="code" class="form-control" placeholder="Group code" required></div><div class="col-md-3"><select name="is_active" class="form-select"><option value="1">Active</option><option value="0">Inactive</option></select></div><div class="col-md-2"><button class="btn btn-primary w-100">Save</button></div></form></div></div>
<x-ui.table><thead><tr><th>Name</th><th>Code</th><th>Status</th></tr></thead><tbody>@forelse($groups as $group)<tr><td>{{ $group->name }}</td><td><code>{{ $group->code }}</code></td><td>{{ $group->is_active?'Active':'Inactive' }}</td></tr>@empty<tr><td colspan="3" class="text-center text-body-secondary py-5">No groups.</td></tr>@endforelse</tbody></x-ui.table>
@endsection
