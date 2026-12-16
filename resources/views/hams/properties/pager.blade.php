@if ($items->hasPages())
    <nav class="toolbar" aria-label="Pages">
        @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
        <span>{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
        @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
    </nav>
@endif
