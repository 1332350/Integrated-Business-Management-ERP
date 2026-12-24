@extends('layouts.app')

@section('title', 'Audit Logs')

@section('content')
<x-ui.page-header title="Audit logs" subtitle="Append-only history of tenant administration and security events." />

<form method="GET" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="search" class="form-label">Search</label>
            <input class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Actor, target, action, IP, reason">
        </div>
        <div class="col-md-2">
            <label for="module" class="form-label">Module</label>
            <select class="form-select" id="module" name="module">
                <option value="">All modules</option>
                @foreach ($modules as $option)<option value="{{ $option }}" @selected(request('module') === $option)>{{ str($option)->title() }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label for="action" class="form-label">Action</label>
            <select class="form-select" id="action" name="action">
                <option value="">All actions</option>
                @foreach ($actions as $option)<option value="{{ $option }}" @selected(request('action') === $option)>{{ str($option)->replace('.', ' ')->title() }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3"><label class="form-label" for="date_from">Date from</label><input class="form-control" type="date" id="date_from" name="date_from" value="{{ request('date_from') }}"></div>
        <div class="col-md-3"><label class="form-label" for="date_to">Date to</label><input class="form-control" type="date" id="date_to" name="date_to" value="{{ request('date_to') }}"></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-outline-secondary" href="{{ route('audit-logs.index') }}">Clear</a></div>
    </div>
</form>

<x-ui.table>
    <x-slot:head>
        <tr><th>Time</th><th>Action</th><th>Actor</th><th>Target</th><th>IP address</th><th>Details</th></tr>
    </x-slot:head>
    @forelse ($logs as $log)
        <tr>
            <td class="text-nowrap">{{ $log->occurred_at?->format('Y-m-d H:i:s') }}</td>
            <td><span class="badge text-bg-light border">{{ str($log->action)->replace('.', ' ')->title() }}</span><small class="d-block text-body-secondary">{{ str($log->module)->title() }}</small></td>
            <td>{{ $log->actor?->name ?: 'System' }}<small class="d-block text-body-secondary">{{ $log->actor?->email }}</small></td>
            <td>{{ $log->targetUser?->name ?: ($log->target_type ? class_basename($log->target_type).' #'.$log->target_id : '—') }}</td>
            <td>{{ $log->ip_address ?: '—' }}</td>
            <td>
                @if ($log->reason)<p class="small mb-1">{{ $log->reason }}</p>@endif
                @if ($log->old_values || $log->new_values)
                    <details>
                        <summary class="small">View changes</summary>
                        <dl class="small mt-2 mb-0">
                            @if ($log->old_values)<dt>Before</dt><dd><pre class="mb-2 text-wrap">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></dd>@endif
                            @if ($log->new_values)<dt>After</dt><dd><pre class="mb-0 text-wrap">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></dd>@endif
                        </dl>
                    </details>
                @else
                    <span class="text-body-secondary">—</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-body-secondary py-4">No audit events match these filters.</td></tr>
    @endforelse
    <x-slot:footer><x-ui.pagination :paginator="$logs" /></x-slot:footer>
</x-ui.table>
@endsection
