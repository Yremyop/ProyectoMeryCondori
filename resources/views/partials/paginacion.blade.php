@if ($paginator->hasPages())
<nav class="pagination" aria-label="Paginación">
  @if ($paginator->onFirstPage())
    <span class="chip is-disabled">← Anterior</span>
  @else
    <a class="chip" href="{{ $paginator->previousPageUrl() }}" rel="prev">← Anterior</a>
  @endif
  <span class="pagination-current">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
  @if ($paginator->hasMorePages())
    <a class="chip" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente →</a>
  @else
    <span class="chip is-disabled">Siguiente →</span>
  @endif
</nav>
@endif
