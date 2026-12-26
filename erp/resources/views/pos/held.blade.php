@extends('layouts.app')
@section('title','Held POS Sales')
@section('content')
<x-ui.page-header title="Held POS sales"/>
<x-ui.table><thead><tr><th>Held number</th><th>Terminal</th><th>Status</th><th></th></tr></thead><tbody>@forelse($held as $sale)<tr><td>{{ $sale->held_number }}</td><td>{{ $sale->terminal_id }}</td><td>{{ ucfirst($sale->status) }}</td><td class="text-end"><form method="POST" action="{{ route('pos.held.resume',$sale) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Resume</button></form></td></tr>@empty<tr><td colspan="4" class="text-center text-body-secondary py-5">No held sales.</td></tr>@endforelse</tbody><x-slot:footer><x-ui.pagination :paginator="$held"/></x-slot:footer></x-ui.table>
@endsection
