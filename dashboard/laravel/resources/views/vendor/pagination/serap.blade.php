@if ($paginator->hasPages())
  <nav class="pagination-nav" role="navigation" aria-label="Navigasi {{ $label ?? 'halaman' }}">
    <div class="pagination-controls">
      @if ($paginator->onFirstPage())
        <span class="pagination-step" aria-disabled="true">
          <x-icon name="arrow-left" />
          <span class="sr-only">Halaman sebelumnya</span>
        </span>
      @else
        <a class="pagination-step" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">
          <x-icon name="arrow-left" />
        </a>
      @endif

      <span class="pagination-status" aria-hidden="true">Hal. {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>

      @foreach ($elements as $element)
        @if (is_string($element))
          <span class="pagination-ellipsis" aria-hidden="true">{{ $element }}</span>
        @endif

        @if (is_array($element))
          @foreach ($element as $page => $url)
            @if ($page == $paginator->currentPage())
              <span class="pagination-number" aria-current="page" aria-label="Halaman {{ $page }}">{{ $page }}</span>
            @else
              <a class="pagination-number" href="{{ $url }}" aria-label="Buka halaman {{ $page }}">{{ $page }}</a>
            @endif
          @endforeach
        @endif
      @endforeach

      @if ($paginator->hasMorePages())
        <a class="pagination-step" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">
          <x-icon name="arrow-right" />
        </a>
      @else
        <span class="pagination-step" aria-disabled="true">
          <x-icon name="arrow-right" />
          <span class="sr-only">Halaman berikutnya</span>
        </span>
      @endif
    </div>
  </nav>
@endif
