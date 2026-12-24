@use('App\Models\Menu')
@php($visible = auth()->user()->visibleMenus())
<x-panel title="Manajemen menu" subtitle="Atur navigasi, kolom tabel, dan hak akses tiap role.">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @can('view-roles')
                <a class="btn" href="{{ route('admin.roles.index') }}"><i class="fa-solid fa-shield-halved"></i>Role & akses</a>
            @endcan
            @can('create-menus')
                <a class="btn primary" href="{{ route('admin.menus.create') }}"><i class="fa-solid fa-plus"></i>Tambah menu</a>
            @endcan
        </div>
    </x-slot:actions>

    <div class="card overflow-hidden">
        @foreach ($menus as $section => $links)
            <section aria-labelledby="group-{{ $section }}">
                <header class="menu-group">
                    <h2 id="group-{{ $section }}">{{ Menu::SECTIONS[$section] }}</h2>
                    <small>{{ count($links) }} menu</small>
                </header>
                @foreach ($links as $link)
                    <div class="menu-row">
                        <span class="menu-position" title="Urutan {{ $link->sort_order }}">{{ $link->sort_order }}</span>
                        <span class="tile {{ $link->is_active ? 'blue' : 'grey' }}"><i class="fa-solid fa-{{ $link->icon }}"></i></span>
                        <div class="menu-name">
                            @if ($visible->has($link->key()))
                                <a class="hover:text-brand hover:underline" href="{{ $link->url() }}">{{ $link->name }}</a>
                            @else
                                {{ $link->name }}
                            @endif
                            <small>{{ parse_url($link->url(), PHP_URL_PATH) }}</small>
                            @unless ($link->isSystem())
                                <small><i class="fa-solid fa-database mr-1" aria-hidden="true"></i> {{ $link->dataTable() }}</small>
                            @endunless
                        </div>
                        <div class="menu-badges">
                            @if ($link->isSystem())<span class="pill grey">Bawaan</span>@endif
                            <span class="pill {{ $link->is_active ? 'green' : 'grey' }}">{{ $link->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        @canany(['edit-menus', 'delete-menus'])
                            <div class="menu-tools">
                                @can('edit-menus', $link)
                                    @unless ($link->isSystem())
                                        <a class="icon-btn" href="{{ route('admin.menus.edit', $link) }}#tabel" aria-label="Pengaturan tabel {{ $link->name }}" title="Pengaturan tabel"><i class="fa-solid fa-table"></i></a>
                                    @endunless
                                    @can('view-roles')
                                        <a class="icon-btn" href="{{ route('admin.menus.edit', $link) }}#akses" aria-label="Hak akses role {{ $link->name }}" title="Hak akses role"><i class="fa-solid fa-shield-halved"></i></a>
                                    @endcan
                                    <a class="icon-btn" href="{{ route('admin.menus.edit', $link) }}" aria-label="Edit {{ $link->name }}" title="Edit menu"><i class="fa-solid fa-pen-to-square"></i></a>
                                @endcan
                                @can('delete-menus', $link)
                                    <button type="button" class="icon-btn danger" data-delete="{{ $link->name }}" data-url="{{ route('admin.menus.destroy', $link) }}" aria-label="Hapus {{ $link->name }}" title="Hapus menu"><i class="fa-solid fa-trash-can"></i></button>
                                @else
                                    @if ($link->isSystem())<span class="icon-btn text-slate-400!" aria-label="Menu bawaan" title="Menu bawaan tidak dapat dihapus"><i class="fa-solid fa-lock"></i></span>@endif
                                @endcan
                            </div>
                        @endcanany
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
    <p class="mt-4 text-sm">Angka lebih kecil tampil lebih dulu di setiap kelompok. Menu bawaan selalu aktif dan tidak dapat dihapus.</p>
    @can('delete-menus')<x-remove />@endcan
</x-panel>
