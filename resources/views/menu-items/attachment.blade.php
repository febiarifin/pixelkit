@use('App\Models\MenuFile')
@use('App\Models\MenuImage')
<div class="attachments">
    @forelse (MenuFile::entries($item->columnValue($column['key'])) as $fileId => $entry)
        <div class="attachment-row">
            @php
                $fileName = MenuFile::name($entry);
                $fileParams = [$menu->slug, $item, $column['key'], $fileId];
            @endphp
            <div class="attachment-info">
                @if (MenuImage::mime($fileName))
                    <a class="image-thumb" data-image-preview href="{{ route('menu.preview', $fileParams) }}"
                        aria-label="Perbesar {{ $fileName }}" aria-haspopup="dialog" title="Perbesar gambar">
                        <img src="{{ route('menu.preview', $fileParams + ['thumb' => 1]) }}" alt="{{ $fileName }}" loading="lazy" decoding="async">
                        <i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i>
                    </a>
                @endif
                <a class="link attachment" href="{{ route('menu.file', $fileParams) }}" download>
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>{{ $fileName }}</span>
                </a>
            </div>
            @if ($allowRemoval ?? false)
                <label class="choice text-sm">
                    <input type="checkbox" name="remove_files[{{ $column['key'] }}][]" value="{{ $fileId }}"
                        aria-label="Hapus {{ MenuFile::name($entry) }} saat disimpan">
                    Hapus
                </label>
            @endif
        </div>
    @empty
        —
    @endforelse
</div>
