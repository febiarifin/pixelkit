@php($rest = \Illuminate\Support\Arr::except($state,[$section['searchKey'],$section['pageKey']]))
<form class="record-search" role="search" method="GET" action="{{ $base }}#bagian-{{ $index }}">
    @foreach ($rest as $input=>$saved)
        <input type="hidden" name="{{ $input }}" value="{{ $saved }}">
    @endforeach
    <input type="search" name="{{ $section['searchKey'] }}" value="{{ $section['search'] }}" maxlength="100" placeholder="Cari {{ $section['menu']->name }}…" aria-label="Cari {{ $section['menu']->name }}">
    <button type="submit" class="btn primary"><i class="fa-solid fa-magnifying-glass"></i>Cari</button>
    @if ($section['search'] !== '')
        <a href="{{ url()->query($base,$rest) }}#bagian-{{ $index }}">Reset</a>
    @endif
</form>
