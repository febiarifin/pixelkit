<x-panel title="Page Generator" subtitle="Susun konten, pilih data dari menu, lalu terbitkan halaman.">
    <x-slot:actions>
        @can('create-pages')<a href="{{ route('admin.pages.create') }}" class="btn primary"><i class="fa-solid fa-plus"></i>Buat halaman</a>@endcan
    </x-slot:actions>
    <div class="card overflow-hidden">
        @forelse ($pages as $page)
            <div class="menu-row page-row">
                <span class="tile {{ $page->published ? 'blue' : 'grey' }}"><i class="fa-solid fa-file-lines"></i></span>
                <div class="menu-name wrap-anywhere">
                    @if ($page->published)
                        <a href="{{ $page->url() }}" target="_blank" class="hover:underline">{{ $page->title }} <i class="fa-solid fa-arrow-up-right-from-square text-xs text-muted"></i></a>
                    @else
                        {{ $page->title }}
                    @endif
                    <small>/p/{{ $page->slug }} · {{ count($page->blocks) }} bagian</small>
                </div>
                <div class="menu-badges">
                    @if ($homepage === $page->id)<span class="pill blue">Beranda</span>@endif
                    <span class="pill grey">{{ $page->isPublic() ? 'Publik' : 'Perlu masuk' }}</span>
                    <span class="pill {{ $page->published ? 'green' : 'grey' }}">{{ $page->published ? 'Terbit' : 'Draf' }}</span>
                </div>
                <div class="menu-tools">
                    @if ($page->manageableBy(auth()->user()))
                        @can('create-pages')
                            <form method="POST" action="{{ route('admin.pages.duplicate',$page) }}">
                                @csrf
                                <button type="submit" class="icon-btn" title="Duplikat sebagai draf" aria-label="Duplikat {{ $page->title }}"><i class="fa-solid fa-copy"></i></button>
                            </form>
                        @endcan
                        <a class="icon-btn" href="{{ route('admin.pages.draft',$page) }}" target="_blank" title="Pratinjau" aria-label="Pratinjau {{ $page->title }}"><i class="fa-solid fa-eye"></i></a>
                        @can('edit-pages')<a href="{{ route('admin.pages.edit',$page) }}" class="icon-btn" title="Edit" aria-label="Edit {{ $page->title }}"><i class="fa-solid fa-pen-to-square"></i></a>@endcan
                        @can('delete-pages')<button type="button" class="icon-btn danger" data-delete="{{ $page->title }}" data-url="{{ route('admin.pages.destroy',$page) }}" title="Hapus" aria-label="Hapus {{ $page->title }}"><i class="fa-solid fa-trash-can"></i></button>@endcan
                    @else
                        <span class="icon-btn" title="Dikelola Admin"><i class="fa-solid fa-lock"></i></span>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center p-10">
                <span class="tile blue mb-4"><i class="fa-solid fa-layer-group"></i></span>
                <h2>Belum ada halaman</h2>
                <p class="mt-2 max-w-md mx-auto">Mulai dengan pengantar singkat, lalu tambahkan bagian data untuk membuat katalog produk atau daftar artikel.</p>
                @can('create-pages')<a class="btn mt-5" href="{{ route('admin.pages.create') }}">Buat halaman pertama</a>@endcan
            </div>
        @endforelse
    </div>
    {{ $pages->links() }}
    @can('delete-pages')<x-remove />@endcan
</x-panel>
