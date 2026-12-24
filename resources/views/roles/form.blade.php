@use('App\Models\Role')
@use('App\Models\Menu')
@php
    $member = $role->id === Role::MEMBER;
    $editable = auth()->user()->role->grants();
    $selected = (array) old('permissions', $errors->any() ? [] : $role->grants());
    $selected = array_intersect($editable, array_filter($selected, 'is_string'));
@endphp
<x-panel :title="$member ? 'Hak akses Member' : ($role->exists ? 'Edit role' : 'Tambah role')" section="Role & akses">
    <x-slot:actions>
        <a href="{{ route('admin.roles.index') }}" class="muted-link"><i class="fa-solid fa-arrow-left"></i> Kembali ke daftar role</a>
    </x-slot:actions>
    <form class="card permission-form" method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif
        @if ($member)
            <div class="role-notice">
                <i class="fa-solid fa-circle-info"></i>
                <span>Perubahan berlaku untuk semua Member, termasuk pengguna baru yang mendaftar sendiri.</span>
            </div>
        @else
            <div class="grid sm:grid-cols-2 gap-5 p-5 sm:p-6 border-b border-line">
                <div class="field">
                    <label for="name">Nama role</label>
                    <input id="name" name="name" value="{{ old('name', $role->name) }}" required maxlength="60" placeholder="Misalnya, Editor">
                </div>
                <div class="field">
                    <label for="description">Deskripsi <span class="text-muted font-normal">(opsional)</span></label>
                    <input id="description" name="description" value="{{ old('description', $role->description) }}" maxlength="255" placeholder="Jelaskan tugas role ini">
                </div>
            </div>
        @endif
        <section class="permissions" data-permissions aria-labelledby="matrix-title">
            <header>
                <div>
                    <h2 id="matrix-title">Hak akses per menu</h2>
                    <p>Memilih tindakan lain akan mengaktifkan izin Lihat pada menu yang sama.</p>
                </div>
                <label class="choice"><input type="checkbox" data-select-all> Pilih semua</label>
            </header>
            <p class="scope-note">
                <i class="fa-solid fa-user-lock" aria-hidden="true"></i>
                <span>Menu dengan relasi <code>user_id</code> ke Pengguna mendukung <b>Data sendiri</b>. Jika Lihat dibatasi, Edit dan Hapus juga terbatas pada data sendiri.</span>
            </p>
            <div class="permission-table">
                <table aria-labelledby="matrix-title">
                    <thead>
                        <tr>
                            <th scope="col">Menu</th>
                            @foreach (Role::ACTIONS as $action)
                                <th scope="col">{{ $action }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (Menu::catalog() as $key => $menu)
                            <tr>
                                <th scope="row">
                                    <i class="fa-solid fa-{{ $menu->icon }}"></i>
                                    {{ $menu->name }}
                                    @unless ($menu->is_active)<small class="block">Nonaktif</small>@endunless
                                </th>
                                @foreach (Role::ACTIONS as $action => $label)
                                    @php
                                        $permission = $action.'-'.$key;
                                    @endphp
                                    <td>
                                        @if (! in_array($action, $menu->actions(), true))
                                            <span aria-label="Tidak tersedia" title="Tidak tersedia">—</span>
                                        @elseif (! in_array($permission, $editable, true))
                                            <i class="fa-solid fa-lock" aria-label="Tidak dapat diberikan" title="Izin ini tidak Anda miliki"></i>
                                        @else
                                            <label>
                                                <input type="checkbox" name="permissions[]" value="{{ $permission }}" data-action="{{ $action }}"
                                                    aria-label="{{ $label }} {{ $menu->name }}" @checked(in_array($permission, $selected, true))>
                                            </label>
                                            @if ($menu->ownerKey() && in_array($action, Role::SCOPED_ACTIONS, true))
                                                <x-data-scope :role="$role" :menu="$menu" :group="$key" :action="$action" :subject="$menu->name" :enabled="in_array($permission, $selected, true)" />
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            @if (! $menu->isSystem() && in_array('view-'.$key, $editable, true))
                                <tr class="role-column-row">
                                    <td colspan="5">
                                        <input type="hidden" name="original_columns[{{ $key }}]" value="{{ old('original_columns.'.$key, $role->columnVersion($menu)) }}">
                                        <details class="column-permissions">
                                            <summary>
                                                <i class="fa-solid fa-table-columns" aria-hidden="true"></i>
                                                Hak akses kolom {{ $menu->name }}
                                                <i class="fa-solid fa-chevron-down ml-auto" aria-hidden="true"></i>
                                            </summary>
                                            <div class="column-permission-body">
                                                <p class="text-sm">Izin kolom mengikuti izin menu. Hanya lihat mencegah pengisian saat tambah dan edit. Kolom wajib yang tidak dapat diisi akan membatasi penambahan data.</p>
                                                @if (auth()->user()->isAdmin())
                                                    <a class="link text-sm" href="{{ route('admin.menus.edit', $menu) }}#tabel">Atur wajib isi per role di Pengaturan tabel</a>
                                                @endif
                                                <div class="column-permission-grid">
                                                    @foreach ($menu->columns() as $column)
                                                        @if (! empty($column['admin_only']))
                                                            <div class="column-permission">
                                                                <span>{{ $column['label'] }}</span>
                                                                <small><i class="fa-solid fa-lock mr-1"></i> Hanya Admin</small>
                                                            </div>
                                                        @else
                                                            @php
                                                                $limit = auth()->user()->role->columnMode($menu, $column);
                                                                $mode = old('column_access.'.$key.'.'.$column['key'], $role->columnMode($menu, $column));
                                                                if ($limit === 'hidden' || ($limit === 'view' && $mode === 'edit')) {
                                                                    $mode = $limit;
                                                                }
                                                            @endphp
                                                            <x-column-access :caption="$column['label']" :mode="$mode" :limit="$limit"
                                                                name="column_access[{{ $key }}][{{ $column['key'] }}]" />
                                                        @endif
                                                    @endforeach
                                                </div>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <footer>
                <span data-count aria-live="polite">{{ count($selected) }} dari {{ count($editable) }} izin dipilih</span>
                <span>— &nbsp; Tindakan tidak tersedia</span>
            </footer>
            @unless (auth()->user()->isAdmin())
                <small><i class="fa-solid fa-lock mr-1"></i> Anda hanya dapat memberikan izin yang Anda miliki.</small>
            @endunless
        </section>
        <div class="form-actions">
            <a class="btn" href="{{ route('admin.roles.index') }}">Batal</a>
            <button class="btn primary" type="submit"><i class="fa-solid fa-check"></i>{{ $role->exists ? 'Simpan perubahan' : 'Tambah role' }}</button>
        </div>
    </form>
</x-panel>
