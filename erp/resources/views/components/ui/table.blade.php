<div {{ $attributes->class(['card', 'shadow-sm']) }}>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            {{ $slot }}
        </table>
    </div>
    @if (isset($footer))
        <div class="card-footer bg-white">{{ $footer }}</div>
    @endif
</div>
