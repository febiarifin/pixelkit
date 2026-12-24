@use('App\Models\Menu')
@use('App\Models\SitePage')
@php
    $data = ($block['type'] ?? null) === 'data';
    $prefix = 'blocks['.$i.']';
    $v = fn ($key,$default='') => is_scalar($block[$key] ?? null) ? $block[$key] : $default;
    $chosen = is_array($block['fields'] ?? null) ? array_values(array_filter($block['fields'],'is_string')) : [];
    $ids = is_array($block['ids'] ?? null) ? implode(', ',array_filter($block['ids'],'is_numeric')) : $v('ids');
@endphp
<section class="card config-box" data-block data-prefix="{{ $prefix }}" data-chosen="{{ json_encode($chosen) }}">
    <header class="flex items-center justify-between gap-2">
        <h3>
            <span class="block-grip" data-grip title="Seret untuk memindahkan bagian" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span>
            <span data-position></span> {{ $data ? 'Data menu' : 'Teks' }}
        </h3>
        <div class="flex">
            <button type="button" class="icon-btn" data-up title="Naik" aria-label="Naikkan bagian"><i class="fa-solid fa-arrow-up"></i></button>
            <button type="button" class="icon-btn" data-down title="Turun" aria-label="Turunkan bagian"><i class="fa-solid fa-arrow-down"></i></button>
            <button type="button" class="icon-btn danger" data-remove-block title="Hapus bagian" aria-label="Hapus bagian"><i class="fa-solid fa-trash-can"></i></button>
        </div>
    </header>
    <input type="hidden" name="{{ $prefix }}[type]" value="{{ $data ? 'data' : 'text' }}">
    <label class="field">Judul bagian<input name="{{ $prefix }}[heading]" value="{{ $v('heading') }}" maxlength="120" placeholder="Opsional"></label>
    @if ($data)
        <div class="config-grid">
            <label class="field">Sumber data
                <select data-source data-current="{{ $v('menu_id') }}" name="{{ $prefix }}[menu_id]" required></select>
            </label>
            @foreach (['layout'=>['Tata letak',SitePage::LAYOUTS],'order'=>['Urutan data',Menu::TABLE_ORDERS]] as $key=>[$label,$choices])
                <label class="field">{{ $label }}
                    <select name="{{ $prefix }}[{{ $key }}]">
                        @foreach ($choices as $value=>$text)
                            <option value="{{ $value }}" @selected($v($key)===$value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label class="field"><span data-limit-label>Jumlah maksimum</span><input type="number" min="1" max="60" required name="{{ $prefix }}[limit]" value="{{ $v('limit',6) }}"></label>
        </div>
        <div class="field">
            <b class="text-sm">Kolom yang ditampilkan</b>
            <small>Centang kolom dan gunakan panah untuk mengatur urutan. Kolom file hanya menampilkan gambar.</small>
            <div data-fields class="page-fields"></div>
            <small data-source-warning role="status"></small>
        </div>
        <div class="field">
            <label for="rows-{{ $i }}">Batasi ke data tertentu</label>
            <div class="flex gap-2 flex-wrap">
                <input id="rows-{{ $i }}" class="flex-1 min-w-40" name="{{ $prefix }}[ids]" data-ids value="{{ $ids }}" placeholder="Semua data sesuai urutan dan batas jumlah">
                <button type="button" class="btn" data-choose><i class="fa-solid fa-list-check"></i>Pilih data</button>
            </div>
            <small>Pilih dari daftar atau masukkan ID dipisah koma. Kosongkan untuk menyertakan data baru secara otomatis.</small>
        </div>
        <div class="row-picker" data-picker hidden>
            <input data-search placeholder="Cari menurut kolom utama" aria-label="Cari data" maxlength="100">
            <div class="row-results" data-results aria-live="polite"></div>
            <div class="flex justify-between">
                <button type="button" data-prev class="muted-link">Sebelumnya</button>
                <button type="button" data-next class="muted-link">Selanjutnya</button>
            </div>
        </div>
        @include('pages.options')
    @else
        <div class="field">
            <label id="text-{{ $i }}-label" for="text-{{ $i }}">Isi teks</label>
            @include('menu-items.editor', ['column'=>['label'=>'isi teks'],'key'=>'text-'.$i,'editorName'=>$prefix.'[body]','required'=>true,'value'=>$v('body')])
        </div>
    @endif
</section>
