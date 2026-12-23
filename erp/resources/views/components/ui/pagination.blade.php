@props(['paginator'])

@if ($paginator->hasPages())
    <nav aria-label="Pagination">
        {{ $paginator->links() }}
    </nav>
@endif
