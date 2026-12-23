@props(['title', 'subtitle' => null])

<div class="erp-page-header">
    <div>
        <h1 class="h2 mb-1">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-body-secondary mb-0">{{ $subtitle }}</p>
        @endif
    </div>
    @if (isset($actions))
        <div class="erp-page-actions">{{ $actions }}</div>
    @endif
</div>
