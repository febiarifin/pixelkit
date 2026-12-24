<x-panel title="Pengguna" :subtitle="auth()->user()->canAny(['create-users', 'edit-users', 'delete-users']) ? 'Kelola akun pengguna dan role mereka.' : 'Daftar akun pengguna · Akses baca saja'">
    @can('create-users')
        <x-slot:actions><a class="btn primary" href="{{ route('admin.users.create') }}"><i class="fa-solid fa-plus"></i>Tambah pengguna</a></x-slot:actions>
    @endcan
    <section class="card">
        <form method="GET" class="filters" action="{{ route('admin.users.index') }}">
            <div class="relative grow">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" name="q" placeholder="Cari nama atau email" aria-label="Cari nama atau email" value="{{ $search }}" maxlength="100">
            </div>
            <select name="role" aria-label="Filter role">
                <option value="">Semua role</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}" @selected($roleId === $role->id)>{{ $role->name }}</option>
                @endforeach
            </select>
            <button class="btn" type="submit">Terapkan</button>
            @if ($search !== '' || $roleId)
                <a class="muted-link px-2" href="{{ route('admin.users.index') }}">Reset</a>
            @endif
        </form>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Nama pengguna</th><th>Role</th><th class="hidden md:table-cell">Bergabung</th>
                        @canany(['edit-users', 'delete-users'])<th class="text-right">Aksi</th>@endcanany
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <div class="person"><x-avatar :user="$user" />
                                    <div><b>{{ $user->name }}</b><small>{{ $user->email }}</small></div>
                                </div>
                            </td>
                            <td><span class="pill {{ $user->isAdmin() ? 'purple' : 'blue' }}">{{ $user->role->name }}</span></td>
                            <td class="hidden md:table-cell text-muted">{{ $user->created_at->translatedFormat('d M Y') }}</td>
                            @canany(['edit-users', 'delete-users'])
                                <td>
                                    <div class="flex justify-end">
                                        @can('edit-users', $user)
                                            <a class="icon-btn" aria-label="Edit {{ $user->name }}" title="Edit" href="{{ route('admin.users.edit', $user) }}"><i class="fa-solid fa-pen-to-square"></i></a>
                                        @endcan
                                        @can('delete-users', $user)
                                            <button class="icon-btn danger" type="button" data-delete="{{ $user->name }}" data-url="{{ route('admin.users.destroy', $user) }}" title="Hapus" aria-label="Hapus {{ $user->name }}"><i class="fa-solid fa-trash-can"></i></button>
                                        @endcan
                                    </div>
                                </td>
                            @endcanany
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center"><p>Tidak ada pengguna yang sesuai.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pages :items="$users" />
    </section>
    @can('delete-users')<x-remove />@endcan
</x-panel>
