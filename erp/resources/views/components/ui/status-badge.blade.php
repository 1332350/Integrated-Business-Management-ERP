@props(['active' => true, 'activeLabel' => 'Active', 'inactiveLabel' => 'Inactive'])

<span {{ $attributes->class(['badge', 'text-bg-success' => $active, 'text-bg-secondary' => ! $active]) }}>
    {{ $active ? $activeLabel : $inactiveLabel }}
</span>
