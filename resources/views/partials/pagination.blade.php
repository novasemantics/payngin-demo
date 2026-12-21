@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <a class="page-btn {{ $paginator->onFirstPage() ? 'disabled' : '' }}"
           href="{{ $paginator->previousPageUrl() ?? '#' }}"
           @if ($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>← Prev</a>
        <span class="muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        <a class="page-btn {{ $paginator->hasMorePages() ? '' : 'disabled' }}"
           href="{{ $paginator->nextPageUrl() ?? '#' }}"
           @if (! $paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>Next →</a>
    </nav>
@endif
