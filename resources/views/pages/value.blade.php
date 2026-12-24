@use('App\Models\MenuEditor')
@use('App\Models\MenuFile')
@use('App\Models\MenuImage')
@php
    $value = $item->columnValue($key);
@endphp
@if ($column['type']==='file')
    <div class="attachments">
        @foreach (MenuFile::entries($value) as $file=>$entry)
            @continue(!MenuImage::mime(MenuFile::name($entry)))
            @php
                $src = $page->isPublic() && ! $preview
                    ? route('pages.image',[$page->slug,$index,$item->id,$key,$file])
                    : route('menu.preview',[$section['menu']->slug,$item->id,$key,$file]);
            @endphp
            <a data-image-preview href="{{ $src }}"><img loading="lazy" src="{{ $table && in_array($options['image'] ?? 'auto',['auto','small'],true) ? $src.'?thumb=1' : $src }}" alt="{{ $column['label'] }} {{ $loop->iteration }}"></a>
        @endforeach
    </div>
@elseif ($column['type']==='editor')
    <div class="rich-text">{!! MenuEditor::clean($value) !!}</div>
@elseif ($column['type']==='relation')
    {{ $section['labels'][$key][$value] ?? '—' }}
@else
    <span class="whitespace-pre-line">{{ $value ?? '—' }}</span>
@endif
