@use('App\Models\MenuFile')
@php
    $record = $section['records'][$item->id] ?? null;
    $target = $record !== null ? $page->detailUrl($options,$record) : $page->url();
    $fileKey = $section['download'];
    $title = isset($section['columns']['title']) ? $item->columnValue('title') : null;
@endphp
<div class="record-actions">
    @if ($record !== null && ! $detail)
        @php
            $href = $preview ? url()->query($base, $state + ['record'=>$record,'prefix'=>$options['prefix'] ?? null]) : url()->query($target,$state);
        @endphp
        <a class="btn primary" href="{{ $href }}">{{ $options['detail_label'] ?? 'Lihat detail' }} <i class="fa-solid fa-arrow-right"></i></a>
    @endif
    @if (!empty($options['phone']))
        @php
            $message = strtr($options['message'] ?? 'Saya tertarik dengan {judul}. {url}',[
                '{judul}'=>$title ?: $page->title,'{id}'=>(string)$item->id,'{url}'=>$target,
            ]);
        @endphp
        <a class="btn wa-action" href="https://wa.me/{{ ltrim($options['phone'],'+') }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-whatsapp"></i>{{ $options['wa_label'] ?? 'WhatsApp' }}</a>
    @endif
    @if (!empty($options['link']))
        <a class="btn" href="{{ str_replace('{id}', (string)$item->id, $options['link']) }}" rel="noopener noreferrer">{{ $options['link_label'] ?? 'Buka tautan' }} <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
    @endif
    @if ($fileKey)
        @foreach (MenuFile::entries($item->columnValue($fileKey)) as $file=>$entry)
            @php
                $src = $page->isPublic() && ! $preview
                    ? route('pages.download',[$page->slug,$index,$item->id,$fileKey,$file])
                    : route('menu.file',[$section['menu']->slug,$item->id,$fileKey,$file]);
            @endphp
            <a class="btn" href="{{ $src }}" download title="{{ MenuFile::name($entry) }}"><i class="fa-solid fa-download"></i>{{ $options['download_label'] ?? 'Unduh' }}{{ $loop->count>1 ? ' '.$loop->iteration : '' }}</a>
        @endforeach
    @endif
</div>
