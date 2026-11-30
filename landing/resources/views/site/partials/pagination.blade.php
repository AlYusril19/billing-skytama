@if($paginator->hasPages())
    <nav class="pagination" aria-label="Halaman">
        @if($paginator->onFirstPage())
            <span class="is-disabled" aria-hidden="true">‹</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Sebelumnya">‹</a>
        @endif
        @for($i = 1; $i <= $paginator->lastPage(); $i++)
            @if($i === $paginator->currentPage())
                <span class="is-current" aria-current="page">{{ $i }}</span>
            @else
                <a href="{{ $paginator->url($i) }}">{{ $i }}</a>
            @endif
        @endfor
        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Berikutnya">›</a>
        @else
            <span class="is-disabled" aria-hidden="true">›</span>
        @endif
    </nav>
@endif
