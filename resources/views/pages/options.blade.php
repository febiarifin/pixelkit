@use('App\Models\SitePage')
@php
    $name = $prefix.'[options]';
    $options = is_array($block['options'] ?? null) ? $block['options'] : [];
    $option = fn ($key,$default='') => is_scalar($options[$key] ?? null) ? $options[$key] : $default;
    $filters = is_array($options['filters'] ?? null) ? array_values($options['filters']) : [];
    $details = is_array($options['details'] ?? null) ? array_values(array_filter($options['details'],'is_string')) : [];
@endphp
<details class="config-details block-options" @if ($filters || $option('paginate') || $option('search')) open @endif>
    <summary><span><i class="fa-solid fa-filter"></i> Filter, pencarian & halaman</span><i class="fa-solid fa-chevron-down"></i></summary>
    <div class="form-stack pt-5">
        <label class="choice"><input type="checkbox" name="{{ $name }}[search]" value="1" @checked($option('search'))>Tampilkan kolom pencarian</label>
        <label class="choice"><input type="checkbox" data-paginate name="{{ $name }}[paginate]" value="1" @checked($option('paginate'))>Bagi hasil menjadi beberapa halaman</label>
        <small>Jika pembagian halaman aktif, pengunjung dapat melihat semua hasil yang sesuai. Batas jumlah berlaku per halaman. Pencarian hanya memakai kolom yang ditampilkan selain file dan relasi.</small>
        <div class="field">
            <b class="text-sm">Syarat data</b>
            <small>Semua syarat yang diisi harus terpenuhi, termasuk saat membuka detail dan file. Contoh, pilih Status, Sama dengan, lalu isi published.</small>
            @for ($n=0; $n<3; $n++)
                @php
                    $filter = is_array($filters[$n] ?? null) ? $filters[$n] : [];
                    $part = $name.'[filters]['.$n.']';
                @endphp
                <div data-filter class="filter-line">
                    <select aria-label="Kolom syarat {{ $n+1 }}" name="{{ $part }}[field]" data-option-source="filter" data-selected="{{ is_string($filter['field'] ?? null) ? $filter['field'] : '' }}">
                        <option value="">Tanpa syarat</option>
                    </select>
                    <select aria-label="Pembanding {{ $n+1 }}" name="{{ $part }}[operator]" data-operator>
                        @foreach (SitePage::OPERATORS as $operator=>$label)
                            <option value="{{ $operator }}" @selected(($filter['operator']??'')===$operator)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input aria-label="Nilai syarat {{ $n+1 }}" data-filter-value name="{{ $part }}[value]" list="choices-{{ $i }}-{{ $n }}" value="{{ is_scalar($filter['value'] ?? null) ? $filter['value'] : '' }}" maxlength="200" placeholder="Nilai">
                    <datalist id="choices-{{ $i }}-{{ $n }}"></datalist>
                </div>
            @endfor
        </div>
    </div>
</details>
<details class="config-details block-options">
    <summary><span><i class="fa-solid fa-table-cells-large"></i> Tampilan data</span><i class="fa-solid fa-chevron-down"></i></summary>
    <div class="config-grid pt-5">
        @foreach ([
            'columns'=>['Kolom kartu di desktop',[''=>'Otomatis',1=>'1 kolom',2=>'2 kolom',3=>'3 kolom',4=>'4 kolom',5=>'5 kolom',6=>'6 kolom']],
            'gap'=>['Jarak antar data',SitePage::GAPS],
            'image'=>['Ukuran gambar',SitePage::IMAGE_SIZES],
            'align'=>['Posisi konten',SitePage::POSITIONS],
        ] as $key=>[$label,$choices])
            <label class="field">{{ $label }}
                <select name="{{ $name }}[{{ $key }}]">
                    @foreach ($choices as $value=>$text)
                        <option value="{{ $value }}" @selected((string)$option($key, $key==='gap' ? 'regular' : '')===(string)$value)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
    </div>
</details>
<details class="config-details block-options" @if ($option('detail_by')) open @endif>
    <summary><span><i class="fa-solid fa-file-lines"></i> Halaman detail</span><i class="fa-solid fa-chevron-down"></i></summary>
    <div class="form-stack pt-5">
        <label class="field">Sumber alamat detail
            <select name="{{ $name }}[detail_by]" data-option-source="detail" data-selected="{{ $option('detail_by') }}">
                <option value="">Tidak aktif</option>
                <option value="id">ID data</option>
            </select>
        </label>
        <div data-detail-panel class="form-stack" hidden>
            <div class="config-grid">
                <label class="field">Teks tombol<input name="{{ $name }}[detail_label]" value="{{ $option('detail_label') }}" maxlength="48" placeholder="Lihat detail"></label>
                <label class="field">Awalan alamat (opsional)<input name="{{ $name }}[prefix]" value="{{ $option('prefix') }}" maxlength="48" placeholder="Contoh, produk" data-detail-prefix></label>
            </div>
            <small data-detail-example></small>
            <small>Gunakan awalan berbeda untuk setiap bagian detail. Slug kosong, tidak valid atau kembar otomatis menggunakan ID.</small>
            <div class="field">
                <b class="text-sm">Kolom khusus halaman detail</b>
                <small>Kosongkan untuk mengikuti kolom daftar. Kolom yang dipilih di sini ikut tersedia bagi audiens halaman.</small>
                <div class="detail-fields" data-details data-selected="{{ json_encode($details) }}"></div>
            </div>
        </div>
    </div>
</details>
<details class="config-details block-options">
    <summary><span><i class="fa-solid fa-arrow-pointer"></i> Tombol aksi</span><i class="fa-solid fa-chevron-down"></i></summary>
    <div class="form-stack pt-5">
        <div class="config-grid">
            <label class="field">Nomor WhatsApp<input name="{{ $name }}[phone]" type="tel" value="{{ $option('phone') }}" maxlength="16" placeholder="628123456789"></label>
            <label class="field">Teks tombol WhatsApp<input name="{{ $name }}[wa_label]" maxlength="48" value="{{ $option('wa_label') }}" placeholder="WhatsApp"></label>
        </div>
        <label class="field">Pesan otomatis<input name="{{ $name }}[message]" maxlength="500" value="{{ $option('message') }}" placeholder="Saya tertarik dengan {judul}. {url}"></label>
        <small>Gunakan {judul}, {id}, atau {url} agar pesan menyesuaikan data.</small>
        <div class="config-grid">
            <label class="field">Tautan lain<input name="{{ $name }}[link]" value="{{ $option('link') }}" maxlength="500" placeholder="https://contoh.id atau /pesan/{id}"></label>
            <label class="field">Teks tombol tautan<input name="{{ $name }}[link_label]" value="{{ $option('link_label') }}" maxlength="48" placeholder="Buka tautan"></label>
            <label class="field">File untuk diunduh
                <select name="{{ $name }}[download]" data-option-source="download" data-selected="{{ $option('download') }}"><option value="">Tidak aktif</option></select>
            </label>
            <label class="field">Teks tombol unduh<input name="{{ $name }}[download_label]" value="{{ $option('download_label') }}" maxlength="48" placeholder="Unduh"></label>
        </div>
        <small>Kosongkan tujuan untuk menonaktifkan tombol. Jika kolom unduhan dipilih, seluruh file pada kolom itu dapat diunduh oleh audiens halaman, termasuk dokumen.</small>
    </div>
</details>
