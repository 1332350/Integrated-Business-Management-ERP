@extends('layouts.app')

@section('title', 'Add Warehouse')

@section('content')
<x-ui.page-header title="Add warehouse" subtitle="Assign a warehouse to a branch." />
@include('warehouses._form', ['action' => route('warehouses.store'), 'method' => 'POST'])
@endsection
