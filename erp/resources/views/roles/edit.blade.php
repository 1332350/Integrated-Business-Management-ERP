@extends('layouts.app')

@section('title', 'Edit Role')

@section('content')
<x-ui.page-header :title="'Edit '.$role->name" subtitle="Update tenant role details.">
    <x-slot:actions><x-ui.button :href="route('roles.show', $role)" variant="outline-secondary">Cancel</x-ui.button></x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('roles.update', $role) }}" data-loading-form>
    @include('roles._form')
</form>
@endsection
