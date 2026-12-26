@extends('layouts.app')

@section('title', 'Workspace access')

@section('content')
<x-ui.page-header
    title="Workspace access is unavailable"
    subtitle="Your account does not currently have an authorized platform destination or an active tenant company workspace."
/>

<div class="card card-body">
    <p class="mb-0">Contact your platform or organization administrator to confirm your account access and workspace setup.</p>
</div>
@endsection
