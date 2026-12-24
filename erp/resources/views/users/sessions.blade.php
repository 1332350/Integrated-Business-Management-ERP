@extends('layouts.app')

@section('title', 'Active Sessions')

@section('content')
<x-ui.page-header title="Active sessions" :subtitle="'Sessions for '.($target->profile?->display_name ?: $target->name).' · '.$target->email">
    <x-slot:actions>
        <x-ui.button :href="route('users.show', $target)" variant="outline-secondary">Back to profile</x-ui.button>
        @if ($canRevoke)
            <form method="POST" action="{{ route('users.sessions.revoke-others', $target) }}" data-confirm="Revoke every other active session for this user?">
                @csrf
                <button class="btn btn-outline-danger" type="submit">Revoke other sessions</button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<x-ui.table>
    <x-slot:head>
        <tr><th>Device / browser</th><th>IP address</th><th>Last active</th><th>Status</th><th class="text-end">Action</th></tr>
    </x-slot:head>
    @forelse ($sessions as $session)
        <tr>
            <td>
                <strong>{{ \Illuminate\Support\Str::limit($session->user_agent ?: 'Unknown device', 110) }}</strong>
                <small class="d-block text-body-secondary">Session #{{ $session->id }}</small>
            </td>
            <td>{{ $session->ip_address ?: 'Unavailable' }}</td>
            <td>{{ $session->last_seen_at?->diffForHumans() ?: 'Unknown' }}</td>
            <td>
                @if (hash_equals($currentSessionHash, $session->session_hash))
                    <span class="badge text-bg-success">Current session</span>
                @else
                    <span class="badge text-bg-light border">Active</span>
                @endif
            </td>
            <td class="text-end">
                @if ($canRevoke)
                    <form method="POST" action="{{ route('users.sessions.revoke', [$target, $session]) }}" data-confirm="Revoke this session? It will be denied on its next request.">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button>
                    </form>
                @else
                    <span class="text-body-secondary">—</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-body-secondary py-4">No active sessions are currently tracked for this user.</td></tr>
    @endforelse
    <x-slot:footer><x-ui.pagination :paginator="$sessions" /></x-slot:footer>
</x-ui.table>
<p class="small text-body-secondary mt-2">Revoked sessions are denied when they make their next request. Session identifiers are stored only as one-way hashes.</p>
@endsection
