@extends('layouts.app')

@section('title', 'Edit Warehouse')

@section('content')
<x-ui.page-header :title="'Edit '.$warehouse->warehouse_name" subtitle="Update warehouse information and branch assignment." />
@include('warehouses._form', ['action' => route('warehouses.update', $warehouse), 'method' => 'PUT'])
@endsection
