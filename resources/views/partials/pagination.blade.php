{{-- PAGE LINKS in the site's style: ‹ Previous  1 2 [3] 4 … 9  Next ›
     Usage: {{ $places->links('partials.pagination') }}
     Laravel fills in $paginator, and $elements = the page numbers with "…" between gaps.
     Nothing is shown when everything fits on one page. --}}
@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pages">
        @if ($paginator->onFirstPage())
            <span class="page-step" aria-disabled="true">
                <x-icon name="arrow-left" size="18" /> <span class="page-step-text">Previous</span>
            </span>
        @else
            <a class="page-step" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                <x-icon name="arrow-left" size="18" /> <span class="page-step-text">Previous</span>
            </a>
        @endif

        <ol class="page-list" role="list">
            @foreach ($elements as $element)
                {{-- a string is the "…" between page groups --}}
                @if (is_string($element))
                    <li><span class="page-gap" aria-hidden="true">…</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <a class="page-num" href="{{ $url }}" aria-current="page" aria-label="Page {{ $page }}, current page">{{ $page }}</a>
                            @else
                                <a class="page-num" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
        </ol>

        @if ($paginator->hasMorePages())
            <a class="page-step" href="{{ $paginator->nextPageUrl() }}" rel="next">
                <span class="page-step-text">Next</span> <x-icon name="arrow-right" size="18" />
            </a>
        @else
            <span class="page-step" aria-disabled="true">
                <span class="page-step-text">Next</span> <x-icon name="arrow-right" size="18" />
            </span>
        @endif
    </nav>
@endif
