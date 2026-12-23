@extends('layouts.app')

@section('title', 'Edit Branch')

@section('content')
<x-ui.page-header :title="'Edit '.$branch->branch_name" subtitle="Update branch details or change its active status." />
@include('branches._form', ['action' => route('branches.update', $branch), 'method' => 'PUT'])
@endsection
