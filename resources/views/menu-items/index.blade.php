@use('App\Models\MenuEditor')
@php
    $edit = auth()->user()->can('edit-menu', $menu);
    $delete = auth()->user()->can('delete-menu', $menu);
@endphp
<x-panel :title="$menu->name" :subtitle="$items->total().' data'">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @can('edit-menus', $menu)
                <a class="btn" href="{{ route('admin.menus.edit', $menu) }}#tabel"><i class="fa-solid fa-table"></i>Pengaturan tabel</a>
            @endcan
            @can('create-menu', $menu)
                <a class="btn primary" href="{{ route('menu.create', $menu->slug) }}"><i class="fa-solid fa-plus"></i>Tambah data</a>
            @else
                @if (in_array('create-'.$menu->key(), auth()->user()->role->grants(), true))
                    <small class="self-center"><i class="fa-solid fa-lock mr-1"></i>Tambah data memerlukan izin mengisi semua kolom wajib.</small>
                @endif
            @endcan
        </div>
    </x-slot:actions>
    <section class="card overflow-hidden">
        @if ($title)
        <form class="filters" action="{{ $menu->url() }}" method="GET" role="search">
            <div class="relative grow">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari berdasarkan {{ $columns->first()['label'] }}" aria-label="Cari berdasarkan {{ $columns->first()['label'] }}">
            </div>
            <button type="submit" class="btn">Cari</button>
            @if ($search !== '')<a class="muted-link" href="{{ $menu->url() }}">Reset</a>@endif
        </form>
        @endif
        <div class="overflow-x-auto">
            <table class="menu-data" aria-label="{{ $menu->name }}">
                <thead>
                    <tr>
                        <th scope="col">No.</th>
                        @foreach ($columns as $column)<th scope="col">{{ $column['label'] }}</th>@endforeach
                        @if ($edit || $delete)<th scope="col" class="text-right">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        @php($rowLabel = $title && $item->title !== null ? $item->title : 'Data #'.$item->id)
                        <tr>
                            <td class="text-muted">{{ $items->firstItem() + $loop->index }}</td>
                            @foreach ($columns as $column)
                                @php($value = $item->columnValue($column['key']))
                                <td @class(['font-semibold' => $loop->first])>
                                    @if ($column['type'] === 'relation')
                                        @if (! $sources->has($column['source_menu_id']) || ($value !== null && ! isset($labels[$column['source_menu_id']][$value])))
                                            <span class="text-muted" title="Menu sumber nonaktif atau tidak dapat diakses"><i class="fa-solid fa-lock mr-1"></i>Terbatas</span>
                                        @elseif (isset($labels[$column['source_menu_id']][$value]))
                                            <span class="pill blue"><i class="fa-solid fa-link mr-1 self-center"></i>{{ $labels[$column['source_menu_id']][$value] }}</span>
                                        @else
                                            —
                                        @endif
                                    @elseif ($column['type'] === 'file')
                                        @include('menu-items.attachment')
                                    @elseif ($column['type'] === 'editor')
                                        <div class="rich-text">{!! MenuEditor::clean($value) ?? '—' !!}</div>
                                    @elseif ($column['type'] === 'select' && $value !== null)
                                        <span class="pill blue">{{ $value }}</span>
                                    @else
                                        <div class="whitespace-pre-wrap wrap-anywhere">{{ $value ?? '—' }}</div>
                                    @endif
                                </td>
                            @endforeach
                            @if ($edit || $delete)
                                <td>
                                    <div class="flex justify-end gap-1">
                                        @if ($edit && auth()->user()->can('edit-menu', [$menu, $item]))
                                            <a class="icon-btn" href="{{ route('menu.edit', [$menu->slug, $item]) }}" aria-label="Edit {{ $rowLabel }}" title="Edit"><i class="fa-solid fa-pen-to-square"></i></a>
                                        @endif
                                        @if ($delete && auth()->user()->can('delete-menu', [$menu, $item]))
                                            <button type="button" class="icon-btn danger" data-delete="{{ $rowLabel }}" data-url="{{ route('menu.destroy', [$menu->slug, $item]) }}" aria-label="Hapus {{ $rowLabel }}" title="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $columns->count() + 1 + (int) ($edit || $delete) }}" class="text-center py-12! whitespace-normal!">
                                <span class="tile blue mb-4"><i class="fa-solid fa-{{ $menu->icon }}"></i></span>
                                <h2>{{ $search === '' ? 'Belum ada data' : 'Data tidak ditemukan' }}</h2>
                                @if ($search === '')
                                    @can('create-menu', $menu)<p class="text-sm mt-2">Pilih Tambah data untuk membuat entri pertama.</p>@endcan
                                @else
                                    <a href="{{ $menu->url() }}" class="link inline-block mt-2">Tampilkan semua data</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pages :items="$items" />
    </section>
    @if ($delete)<x-remove />@endif
    @if ($columns->contains('type', 'file'))
        @include('menu-items.image-viewer')
    @endif
</x-panel>
