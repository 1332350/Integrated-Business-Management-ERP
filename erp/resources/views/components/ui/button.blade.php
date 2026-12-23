@props(['href' => null, 'variant' => 'primary', 'size' => null, 'type' => 'button', 'loading' => false])

@php
    $classes = ['btn', 'btn-'.$variant];
    if ($size) {
        $classes[] = 'btn-'.$size;
    }
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" @if ($loading) data-loading-button data-loading-text="Working…" @endif {{ $attributes->class($classes) }}>
        @if ($loading)
            <span data-button-label>{{ $slot }}</span>
        @else
            {{ $slot }}
        @endif
    </button>
@endif
