@if ($items->hasPages())
    <nav class="toolbar" aria-label="Pages">
        @if ($items->previousPageUrl())<a class="button small" href="{{ $items->previousPageUrl() }}"><i class="fas fa-chevron-left" aria-hidden="true"></i>Previous</a>@endif
        <span>{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
        @if ($items->nextPageUrl())<a class="button small" href="{{ $items->nextPageUrl() }}">Next<i class="fas fa-chevron-right" aria-hidden="true"></i></a>@endif
    </nav>
@endif
