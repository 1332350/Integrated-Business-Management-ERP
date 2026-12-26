@extends('layouts.app')
@section('title','Open POS Session')
@section('content')
<x-ui.page-header title="Open POS session"/>
<form method="POST" action="{{ route('pos.sessions.open') }}" class="card erp-card">@csrf<div class="card-body row g-3"><div class="col-md-8"><label class="form-label">Terminal</label><select name="terminal_id" class="form-select" required><option value="">Select terminal</option>@foreach($terminals as $terminal)<option value="{{ $terminal->id }}">{{ $terminal->terminal_code }} · {{ $terminal->terminal_name }}</option>@endforeach</select></div><div class="col-md-4"><label class="form-label">Opening float</label><input name="opening_float" type="number" min="0" step="0.0001" value="0" class="form-control" required></div></div><div class="card-footer bg-white d-flex justify-content-between"><a class="btn btn-outline-secondary" href="{{ route('pos.dashboard') }}">Cancel</a><button class="btn btn-primary">Open session</button></div></form>
@endsection
