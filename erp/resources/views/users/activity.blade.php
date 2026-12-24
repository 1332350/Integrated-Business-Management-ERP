@extends('layouts.app')

@section('title', 'User Activity')

@section('content')
<x-ui.page-header title="User activity" :subtitle="'Audit history for '.$target->name">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>
<x-ui.table>
    <thead><tr><th>Event</th><th>Actor</th><th>Reason</th><th>When</th></tr></thead>
    <tbody>
    @forelse ($activities as $activity)
        <tr><td><strong>{{ str($activity->action)->replace('.', ' ')->title() }}</strong><small class="d-block text-body-secondary">{{ $activity->module }}</small></td>
            <td>{{ $activity->actor?->name ?? 'System' }}</td><td>{{ $activity->reason ?: '—' }}</td><td>{{ $activity->occurred_at->toDayDateTimeString() }}</td></tr>
    @empty<tr><td colspan="4" class="text-center text-body-secondary py-5">No activity recorded.</td></tr>@endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$activities" /></x-slot:footer>
</x-ui.table>
@endsection
