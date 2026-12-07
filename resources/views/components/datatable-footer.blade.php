@props(['paginator'])
<div class="datatable-footer"><p role="status">Showing <strong>{{ $paginator->firstItem() ?? 0 }}</strong> to <strong>{{ $paginator->lastItem() ?? 0 }}</strong> of <strong>{{ number_format($paginator->total()) }}</strong> entries</p><div>{{ $paginator->onEachSide(1)->links() }}</div></div>
