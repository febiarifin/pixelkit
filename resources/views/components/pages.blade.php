@props(['items'])
@if ($items->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3 p-5 border-t border-line text-sm" aria-label="Paginasi">
        <p>{{ $items->firstItem() }}–{{ $items->lastItem() }} dari {{ $items->total() }}</p>
        <div class="flex items-center gap-3">
            @if ($items->previousPageUrl())<a class="btn" href="{{ $items->previousPageUrl() }}" aria-label="Sebelumnya"><i class="fa-solid fa-angle-left"></i></a>@endif
            {{ $items->currentPage() }} / {{ $items->lastPage() }}
            @if ($items->nextPageUrl())<a class="btn" href="{{ $items->nextPageUrl() }}" aria-label="Berikutnya"><i class="fa-solid fa-angle-right"></i></a>@endif
        </div>
    </nav>
@endif
