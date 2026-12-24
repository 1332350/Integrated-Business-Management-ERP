@extends('layouts.app')

@section('title', 'Create Role')

@section('content')
<x-ui.page-header title="Create role" subtitle="Define a tenant role, then configure its permissions.">
    <x-slot:actions><x-ui.button :href="route('roles.index')" variant="outline-secondary">Back to roles</x-ui.button></x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('roles.store') }}" data-loading-form>
    @include('roles._form')
</form>
@endsection
