@use('App\Models\SitePage')
@php
    $editing = $page->exists;
    $field = fn ($key,$default='') => is_scalar($value=old($key,$default)) ? $value : '';
    $look = fn ($key,$default='') => $field('appearance.'.$key,$page->appearance[$key] ?? $default);
    $blocks = old('blocks',$page->blocks ?? []);
    $blocks = is_array($blocks) ? array_values(array_filter(array_slice($blocks,0,SitePage::MAX_BLOCKS),'is_array')) : [];
@endphp
<x-panel :title="$editing ? 'Edit halaman' : 'Buat halaman'" section="Page Generator" subtitle="Atur tampilan dan isi halaman. Pratinjau dapat dibuka sebelum menyimpan.">
    <x-slot:actions><a class="muted-link" href="{{ route('admin.pages.index') }}"><i class="fa-solid fa-arrow-left"></i>Semua halaman</a></x-slot:actions>
    <form method="POST" enctype="multipart/form-data" class="menu-editor configuration" data-builder data-sources="{{ json_encode($sources) }}" data-max="{{ SitePage::MAX_BLOCKS }}"
        action="{{ $editing ? route('admin.pages.update',$page) : route('admin.pages.store') }}">
        @csrf
        <input type="hidden" name="builder" value="1">
        @if ($editing) @method('PUT') @endif
        <section class="card config-box">
            <h2><i class="fa-solid fa-file-lines"></i>Detail halaman</h2>
            <div class="config-grid">
                <label class="field">Judul halaman
                    <input name="title" data-page-title maxlength="120" required value="{{ $field('title',$page->title) }}" placeholder="Katalog produk">
                </label>
                <label class="field">Alamat halaman
                    <span class="slug-field"><span>/p/</span><input name="slug" data-page-slug required maxlength="100" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="katalog-produk" value="{{ $field('slug',$page->slug) }}"></span>
                </label>
            </div>
            <label class="field">Ringkasan
                <textarea rows="2" maxlength="500" name="summary" placeholder="Tampil di bawah judul dan sebagai deskripsi mesin pencari.">{{ $field('summary',$page->summary) }}</textarea>
            </label>
            <div class="config-grid">
                <label class="field">Siapa yang bisa membuka halaman?
                    <select name="audience" data-audience>
                        <option value="members">Pengguna yang sudah masuk</option>
                        @can('admin')<option value="public" @selected($field('audience',$page->audience)==='public')>Publik, termasuk tamu</option>@endcan
                    </select>
                </label>
                <label class="field">Status
                    <select name="published">
                        <option value="0">Draf</option>
                        <option value="1" @selected($field('published',$page->published))>Terbit</option>
                    </select>
                </label>
            </div>
            <input type="hidden" name="show_nav" value="0">
            <label class="choice"><input name="show_nav" type="checkbox" value="1" @checked($field('show_nav',$page->show_nav))>Tampilkan di navigasi situs setelah terbit</label>
            <p class="page-note" data-access-hint>Data yang terlihat mengikuti izin menu, kolom, dan cakupan data setiap pengguna.</p>
            @if ($editing && \App\Models\SiteSetting::current()->homepage_id === $page->id)
                <p class="page-note">Halaman ini adalah beranda. Mengubahnya ke draf atau membatasi akses akan mengembalikan beranda bawaan.</p>
            @endif
        </section>
        <section class="card config-box">
            <h2><i class="fa-solid fa-palette"></i>Tampilan</h2>
            <div class="config-grid">
                @foreach ([
                    'theme'=>['Tema',SitePage::THEMES],
                    'align'=>['Posisi judul',['left'=>'Rata kiri','center'=>'Tengah']],
                    'width'=>['Lebar konten',['wide'=>'Lebar','narrow'=>'Ringkas']],
                ] as $key=>[$label,$choices])
                    <label class="field">{{ $label }}
                        <select name="appearance[{{ $key }}]">
                            @foreach ($choices as $value=>$text)
                                <option value="{{ $value }}" @selected($look($key)===$value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label class="field">Warna aksen
                    <span class="flex gap-2"><input type="color" class="max-w-16" data-color-choice aria-label="Pilih warna" value="{{ $look('accent') ?: \App\Models\SiteSetting::current()->option('accent','#345bfa') }}">
                    <input type="text" name="appearance[accent]" data-color-text value="{{ $look('accent') }}" pattern="#[0-9a-fA-F]{6}" placeholder="Ikuti warna situs" maxlength="7"></span>
                </label>
                <label class="field">Teks tombol <input name="appearance[button]" value="{{ $look('button') }}" maxlength="48" placeholder="Opsional, misalnya Hubungi kami"></label>
                <label class="field">Tujuan tombol <input name="appearance[url]" value="{{ $look('url') }}" maxlength="500" placeholder="/p/kontak atau https://..."></label>
            </div>
        </section>
        @include('pages.seo')
        <div class="flex items-center justify-between pt-3"><h2>Isi halaman</h2><small data-block-count aria-live="polite"></small></div>
        <small>Seret pegangan di kiri judul bagian atau gunakan tombol panah untuk mengubah urutan.</small>
        <div data-blocks class="form-stack">
            @foreach ($blocks as $index=>$block)
                @include('pages.block',['i'=>$index,'block'=>$block])
            @endforeach
        </div>
        @foreach (['text','data'] as $type)
            <template data-block-template="{{ $type }}">@include('pages.block',['i'=>'__INDEX__','block'=>['type'=>$type]])</template>
        @endforeach
        <div class="block-buttons">
            <p class="text-center w-full text-sm" data-empty>Pilih teks untuk menulis sendiri atau data menu untuk mengambil konten dari tabel.</p>
            <button type="button" class="btn" data-add-block="text"><i class="fa-solid fa-paragraph"></i>Tambah teks</button>
            <button type="button" class="btn" data-add-block="data"><i class="fa-solid fa-table"></i>Tambah data menu</button>
        </div>
        <input type="hidden" name="builder_complete" value="1">
        <div class="card form-actions">
            <button type="submit" class="btn" formtarget="_blank" formaction="{{ $editing ? route('admin.pages.preview-edit',$page) : route('admin.pages.preview') }}"><i class="fa-solid fa-eye"></i>Pratinjau</button>
            <button type="submit" class="btn primary"><i class="fa-solid fa-check"></i>Simpan halaman</button>
        </div>
    </form>
</x-panel>
