@extends('layouts.app')

@section('title', 'User Invitations')

@section('content')
<x-ui.page-header title="Invitations" subtitle="Track, resend or revoke workspace onboarding invitations.">
    <x-slot:actions>
        <x-ui.button :href="route('users.index')" variant="outline-secondary">Back to users</x-ui.button>
        <x-ui.button :href="route('users.create')">Invite user</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.table>
    <thead><tr><th>Invitee</th><th>Assigned roles</th><th>Invited by</th><th>Expires</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    @forelse ($invitations as $invitation)
        @php
            $state = $invitation->accepted_at ? 'Accepted' : ($invitation->revoked_at ? 'Revoked' : ($invitation->expires_at->isPast() ? 'Expired' : 'Pending'));
            $badge = match ($state) {'Accepted' => 'success', 'Pending' => 'warning', 'Revoked', 'Expired' => 'secondary'};
        @endphp
        <tr>
            <td><strong>{{ $invitation->user?->profile?->display_name ?: $invitation->user?->name ?: $invitation->email }}</strong><small class="d-block text-body-secondary">{{ $invitation->email }}</small></td>
            <td>{{ $invitation->roles->pluck('name')->join(', ') ?: '—' }}</td>
            <td>{{ $invitation->invitedBy?->name ?: 'System' }}</td>
            <td>{{ $invitation->expires_at->toDayDateTimeString() }}</td>
            <td><span class="badge text-bg-{{ $badge }}">{{ $state }}</span></td>
            <td class="text-end text-nowrap">
                @if (! $invitation->accepted_at && ! $invitation->revoked_at)
                    <form class="d-inline" method="POST" action="{{ route('users.invitations.resend', $invitation) }}" data-confirm="Send a new invitation link to {{ $invitation->email }}?">
                        @csrf<button class="btn btn-sm btn-outline-primary" type="submit">Resend</button>
                    </form>
                    <form class="d-inline" method="POST" action="{{ route('users.invitations.revoke', $invitation) }}" data-confirm="Revoke this invitation?">
                        @csrf<button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button>
                    </form>
                @endif
                @if ($invitation->user)<a class="btn btn-sm btn-outline-secondary" href="{{ route('users.show', $invitation->user) }}">Profile</a>@endif
            </td>
        </tr>
    @empty<tr><td colspan="6" class="text-center text-body-secondary py-5">No invitations have been sent.</td></tr>@endforelse
    </tbody>
    <x-slot:footer><x-ui.pagination :paginator="$invitations" /></x-slot:footer>
</x-ui.table>
@endsection
