@extends('layouts.app')

@section('title', 'Add Branch')

@section('content')
<x-ui.page-header title="Add branch" subtitle="Create a new company location." />
@include('branches._form', ['action' => route('branches.store'), 'method' => 'POST'])
@endsection
