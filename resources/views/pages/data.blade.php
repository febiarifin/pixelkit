@php
    $table = $section['layout']==='table';
    $options = $section['options'];
    $pagination = $section['pagination'];
    $actions = $section['records'] || $section['download'] || ! empty($options['phone']) || ! empty($options['link']);
@endphp
@if (! empty($options['search']))
    @include('pages.search')
@endif
@if ($section['items']->isEmpty())
    <p>{{ $section['search'] !== '' ? 'Tidak ada hasil untuk pencarian tersebut.' : 'Belum ada data untuk ditampilkan.' }}</p>
@else
    <div class="records layout-{{ $section['layout'] }} spacing-{{ $options['gap'] ?? 'regular' }} photos-{{ $options['image'] ?? 'auto' }} position-{{ $options['align'] ?? 'left' }}"
        @if (! empty($options['columns'])) style="--card-columns: {{ (int)$options['columns'] }}" @endif>
        @if ($table)
            <table>
                <thead><tr>
                    @foreach ($section['columns'] as $column)<th scope="col">{{ $column['label'] }}</th>@endforeach
                    @if ($actions)<th scope="col">Aksi</th>@endif
                </tr></thead>
                <tbody>
        @endif
        @foreach ($section['items'] as $item)
            @if ($table)<tr>@else<article>@endif
            @foreach ($section['columns'] as $key=>$column)
                @if ($table)
                    <td>
                @else
                    <div class="record-field @if ($key==='title') record-title @endif">
                        @if ($key!=='title' && $column['type']!=='file')<small>{{ $column['label'] }}</small>@endif
                @endif
                @include('pages.value')
                @if ($table)</td>@else</div>@endif
            @endforeach
            @if ($actions)
                @if ($table)<td>@endif
                @include('pages.actions')
                @if ($table)</td>@endif
            @endif
            @if ($table)</tr>@else</article>@endif
        @endforeach
        @if ($table)
                </tbody>
            </table>
        @endif
    </div>
@endif
@if ($pagination && ($pagination->hasPages() || $pagination->currentPage()>1))
    <nav class="record-pager" aria-label="Halaman {{ $section['heading'] ?? $section['menu']->name }}">
        @if ($pagination->currentPage()>1)
            <a class="btn" href="{{ $pagination->url(min($pagination->lastPage(),$pagination->currentPage()-1)) }}"><i class="fa-solid fa-angle-left"></i>Sebelumnya</a>
        @endif
        <small>Halaman {{ $pagination->currentPage() }} dari {{ $pagination->lastPage() }} · {{ $pagination->total() }} data</small>
        @if ($pagination->hasMorePages())
            <a class="btn" href="{{ $pagination->nextPageUrl() }}">Berikutnya<i class="fa-solid fa-angle-right"></i></a>
        @endif
    </nav>
@endif
