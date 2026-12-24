@use('App\Models\Menu')
<x-panel :title="$menu->exists ? 'Edit menu' : 'Tambah menu'" section="Manajemen menu">
    <x-slot:actions>
        <a href="{{ route('admin.menus.index') }}" class="muted-link"><i class="fa-solid fa-arrow-left"></i> Kembali ke daftar menu</a>
    </x-slot:actions>

    <form class="menu-editor max-w-4xl" method="POST" action="{{ $menu->exists ? route('admin.menus.update', $menu) : route('admin.menus.store') }}">
        @csrf
        @if ($menu->exists) @method('PUT') @endif
        <nav class="menu-jumps" aria-label="Bagian pengaturan menu">
            <a href="#detail"><i class="fa-solid fa-list-ul"></i> Detail menu</a>
            @unless ($menu->isSystem())<a href="#tabel"><i class="fa-solid fa-table"></i> Pengaturan tabel</a>@endunless
            @if ($roles->isNotEmpty())<a href="#akses"><i class="fa-solid fa-shield-halved"></i> Hak akses role</a>@endif
        </nav>
        <section class="card" id="detail" aria-label="Detail menu">
        <div class="role-notice">
            <i class="fa-solid fa-circle-info"></i>
            @if ($menu->isSystem())
                <span>Menu bawaan memakai tampilan halaman tetap. Anda bisa menyesuaikan navigasi dan hak akses role.</span>
            @elseif ($menu->exists)
                <span>Perubahan nama dan alamat menu tidak mengubah data atau hak akses yang sudah disimpan.</span>
            @else
                <span>Menu baru otomatis muncul di <b>Role & akses</b>. Atur kolom tabel dan pilih role yang boleh mengaksesnya di bawah.</span>
            @endif
        </div>
        <div class="grid sm:grid-cols-2 items-start gap-5 p-5 sm:p-6">
            <div class="field">
                <label for="name">Nama menu</label>
                <input id="name" name="name" value="{{ old('name', $menu->name) }}" required maxlength="60" placeholder="Misalnya, Inventaris">
            </div>
            <div class="field">
                <label for="slug">Alamat menu</label>
                @if ($menu->isSystem())
                    <input id="slug" value="{{ parse_url($menu->url(), PHP_URL_PATH) }}" disabled>
                @else
                    <div class="menu-slug">
                        <span>/menu/</span>
                        <input id="slug" name="slug" value="{{ old('slug', $menu->slug) }}" maxlength="80" placeholder="inventaris" aria-describedby="slug-help">
                    </div>
                    <small id="slug-help">Kosongkan untuk mengikuti nama menu.</small>
                @endif
            </div>
            <div class="field">
                <label for="section">Kelompok menu</label>
                <select id="section" name="section" required>
                    @foreach (Menu::SECTIONS as $key => $title)
                        <option value="{{ $key }}" @selected(old('section', $menu->section) === $key)>{{ $title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="sort_order">Urutan</label>
                <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', $menu->sort_order) }}" min="0" max="9999" required>
                <small>Angka lebih kecil tampil lebih dulu dalam kelompok.</small>
            </div>
            <fieldset class="sm:col-span-2">
                <legend class="mb-3 text-sm font-semibold">Ikon Font Awesome</legend>
                <div class="menu-icons">
                    @foreach (Menu::ICONS as $icon => $label)
                        <label title="{{ $label }}">
                            <input class="sr-only" type="radio" name="icon" value="{{ $icon }}" aria-label="{{ $label }}" @checked(old('icon', $menu->icon) === $icon) required>
                            <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>
        @unless ($menu->isSystem())
            <label class="setting-row border-t border-line justify-between">
                <span><b>Menu aktif</b><small>Jika dinonaktifkan, menu disembunyikan dan halamannya tidak dapat dibuka oleh siapa pun.</small></span>
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" role="switch" class="switch" name="is_active" value="1" @checked(old('is_active', $menu->is_active))>
            </label>
        @endunless
        </section>
        @unless ($menu->isSystem())
            @include('menus.table')
        @endunless
        @if ($roles->isNotEmpty())
            @include('menus.access')
        @endif
        <div class="form-actions card">
            <a class="btn" href="{{ route('admin.menus.index') }}">Batal</a>
            <button class="btn primary" type="submit"><i class="fa-solid fa-check"></i>{{ $menu->exists ? 'Simpan perubahan' : 'Tambah menu' }}</button>
        </div>
    </form>
</x-panel>
