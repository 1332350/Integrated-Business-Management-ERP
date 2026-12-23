@props(['type' => 'info', 'message' => null, 'dismissible' => true])

@if ($message)
    <div {{ $attributes->class(['alert', 'alert-'.$type, 'alert-dismissible' => $dismissible]) }} role="{{ $type === 'danger' ? 'alert' : 'status' }}">
        {{ $message }}
        @if ($dismissible)
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        @endif
    </div>
@endif
