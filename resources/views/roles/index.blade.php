@use('App\Models\Role')
@use('App\Models\Menu')
<x-panel title="Role & akses" :subtitle="auth()->user()->canAny(['create-roles','edit-roles','delete-roles']) ? 'Atur hak akses untuk setiap kelompok pengguna.' : 'Daftar role · Akses baca saja'">
    @can('create-roles')
        <x-slot:actions><a class="btn primary" href="{{ route('admin.roles.create') }}"><i class="fa-solid fa-plus"></i>Tambah role</a></x-slot:actions>
    @endcan
    <div class="grid gap-5 md:grid-cols-2 2xl:grid-cols-3 mb-5">
        @foreach ($roles as $role)
            @php($grants = $role->grants())
            <article class="card p-5 sm:p-6 flex flex-col gap-4 wrap-anywhere">
                <header class="flex items-center gap-3">
                    <span class="tile {{ $role->isSystem() ? 'blue' : 'purple' }}"><i class="fa-solid fa-{{ $role->id === Role::ADMIN ? 'user-shield' : 'users' }}"></i></span>
                    <div>
                        <h2>{{ $role->name }}</h2>
                        @can('view-users')
                            <a class="link text-sm" href="{{ route('admin.users.index', ['role' => $role]) }}">{{ $role->users_count }} pengguna</a>
                        @else
                            <small>{{ $role->users_count }} pengguna</small>
                        @endcan
                    </div>
                    @if ($role->isSystem())<span class="pill grey ml-auto">Bawaan</span>@endif
                </header>
                @if ($role->description)<p class="text-sm">{{ $role->description }}</p>@endif
                <ul class="role-grants grow">
                    @foreach (Menu::catalog() as $key => $menu)
                        @if (in_array('view-'.$key, $grants, true))
                            <li>
                                <span>{{ $menu->name }} @unless ($menu->is_active)<small>(Nonaktif)</small>@endunless</span>
                                <span>
                                    @foreach (Role::ACTIONS as $action => $label)
                                        @if (in_array($action.'-'.$key, $grants, true))
                                            <span @class(['badge-access', 'green' => $action === 'create', 'blue' => $action === 'view', 'purple' => $action === 'edit', 'red' => $action === 'delete'])>{{ $label }}{{ $role->ownOnly($menu, $action) ? ' · sendiri' : '' }}</span>
                                        @endif
                                    @endforeach
                                </span>
                            </li>
                        @endif
                    @endforeach
                    @if (empty($grants))<li>Belum ada izin menu</li>@endif
                </ul>
                <footer class="border-t border-line pt-4 min-h-15 flex items-center justify-between gap-2">
                    <small>{{ count($grants) }} izin dipilih</small>
                    <div class="flex items-center gap-2">
                        @can('delete-roles', $role)
                            <button type="button" class="icon-btn danger" data-delete="{{ $role->name }}" data-url="{{ route('admin.roles.destroy', $role) }}" aria-label="Hapus {{ $role->name }}" title="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                        @endcan
                        @can('edit-roles', $role)
                            <a class="btn" href="{{ route('admin.roles.edit', $role) }}" aria-label="Atur akses {{ $role->name }}"><i class="fa-solid fa-sliders"></i>Atur akses</a>
                        @else
                            @if ($role->id === Role::ADMIN)
                                <small><i class="fa-solid fa-lock mr-1"></i> Akses penuh</small>
                            @endif
                        @endcan
                    </div>
                </footer>
            </article>
        @endforeach
    </div>
    <x-pages :items="$roles" />
    @can('delete-roles')<x-remove />@endcan
</x-panel>
