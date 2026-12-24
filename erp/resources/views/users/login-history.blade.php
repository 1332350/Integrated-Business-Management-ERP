@extends('layouts.app')

@section('title', 'Login History')

@section('content')
<x-ui.page-header title="Login history" :subtitle="'Sign-in activity for '.$target->name">
    <x-slot:actions><x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button></x-slot:actions>
</x-ui.page-header>
<x-ui.table>
    <thead><tr><th>Result</th><th>Event</th><th>IP address</th><th>Device / browser</th><th>Time</th></tr></thead>
    <tbody>
    @forelse ($histories as $history)
        <tr><td><span class="badge text-bg-{{ $history->succeeded ? 'success' : 'danger' }}">{{ $history->succeeded ? 'Successful' : 'Failed' }}</span></td>
            <td>{{ str($history->event)->replace('_', ' ')->title() }}</td><td>{{ $history->ip_address ?: '—' }}</td>
            <td class="text-break">{{ \Illuminate\Support\Str::limit($history->user_agent ?: '—', 90) }}</td><td>{{ $history->occurred_at->toDayDateTimeString() }}</td></tr>
    @empty<tr><td colspan="5" class="text-center text-body-secondary py-5">No sign-in events recorded.</td></tr>@endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$histories" /></x-slot:footer>
</x-ui.table>
@endsection
