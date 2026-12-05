@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <span>Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</span>
        <div>
            @if ($paginator->previousPageUrl())<a class="button button-secondary button-small" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
            @if ($paginator->nextPageUrl())<a class="button button-secondary button-small" href="{{ $paginator->nextPageUrl() }}">Next</a>@endif
        </div>
    </nav>
@endif
