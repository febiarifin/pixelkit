@php
    $item = $section['items']->first();
    $options = $section['options'];
    $table = false;
@endphp
<article class="records record-detail position-{{ $options['align'] ?? 'left' }} spacing-{{ $options['gap'] ?? 'regular' }} photos-{{ $options['image'] ?? 'auto' }}">
    @foreach ($section['columns'] as $key=>$column)
        @continue($key === 'title')
        <div class="record-field">
            @if ($column['type'] !== 'file')<h2>{{ $column['label'] }}</h2>@endif
            @include('pages.value')
        </div>
    @endforeach
    @include('pages.actions')
</article>
