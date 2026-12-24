@use('App\Models\Menu')
@php
    $columns = old('table_columns', $menu->columns());
    if (! is_array($columns) || ! array_is_list($columns) || ! $columns || count($columns) > Menu::MAX_COLUMNS) {
        $columns = $menu->columns();
    }
    $savedNames = $menu->exists ? $menu->columnNames() : [];
    $tableName = old('table_name', $menu->table_name);
@endphp
<section id="tabel" class="card permissions" data-table-builder data-limit="{{ Menu::MAX_COLUMNS }}" aria-labelledby="table-title">
    <header>
        <div>
            <h2 id="table-title">Pengaturan tabel</h2>
            <p>Anda bisa mengubah label di aplikasi tanpa mengganti nama di database.</p>
        </div>
        @if ($menu->exists)
            <span class="inline-flex items-center gap-2 text-sm rounded-lg px-3 py-2 blue">
                <i class="fa-solid fa-database" aria-hidden="true"></i><code>{{ $menu->dataTable() }}</code>
            </span>
        @endif
    </header>
    <div class="grid md:grid-cols-3 gap-4 mb-4">
        <div class="field">
            <label for="table_name">Nama tabel database</label>
            <input class="font-mono" id="table_name" name="table_name" value="{{ is_string($tableName) ? $tableName : '' }}"
                maxlength="63" pattern="[a-z][a-z0-9_]{0,62}" spellcheck="false" autocomplete="off"
                placeholder="{{ $menu->table_name ?? 'Otomatis dari alamat' }}" aria-describedby="sql-help">
        </div>
        <div class="field">
            <label for="per_page">Baris per halaman</label>
            <select name="per_page" id="per_page">
                @foreach (Menu::PAGE_SIZES as $size)
                    <option value="{{ $size }}" @selected(old('per_page', $menu->per_page ?? 12) == $size)>{{ $size }} baris</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="table_order">Urutan data</label>
            <select name="table_order" id="table_order">
                @foreach (Menu::TABLE_ORDERS as $key => $label)
                    <option value="{{ $key }}" @selected(old('table_order', $menu->table_order) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <p id="sql-help" class="mb-5 text-sm text-muted">
        Awali nama tabel dan kolom dengan huruf kecil. Gunakan huruf kecil, angka, dan garis bawah, misalnya <code>articles</code> dan <code>user_id</code>.
        Jika isian kosong, aplikasi membuat nama untuk tabel dan kolom baru serta mempertahankan nama yang sudah ada.
    </p>
    @if (auth()->user()->isAdmin())
        <p class="scope-note">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span>Buka <b>Hak akses kolom dan wajib isi</b> untuk mengatur setiap role. Agar hanya Admin yang perlu mengisi harga beli, matikan <b>Wajib</b> lalu pilih <b>Wajib</b> untuk Admin. Aktifkan <b>Hanya Admin</b> untuk merahasiakan nilainya.</span>
        </p>
    @endif
    <div class="column-list" data-columns>
        @foreach ($columns as $index => $column)
            @include('menus.column', ['index' => $index, 'column' => $column])
        @endforeach
    </div>
    <template data-column-template>
        @include('menus.column', ['index' => 'new', 'column' => ['visible' => true]])
    </template>
    <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
        <button type="button" class="btn" data-add-column><i class="fa-solid fa-plus"></i>Tambah kolom</button>
        <small data-column-count aria-live="polite"></small>
    </div>
    <p class="mt-4 text-sm">Kolom pertama menjadi acuan pencarian. Matikan <b>Tampil</b> untuk menyembunyikan kolom tanpa menghapusnya. Jika tabel sudah berisi data, tambahkan kolom baru sebagai opsional dan lengkapi data sebelum mengaktifkan <b>Wajib</b>.</p>
</section>
