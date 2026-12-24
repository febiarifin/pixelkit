@use('App\Models\Role')
<section id="akses" class="card permissions" data-permissions aria-labelledby="role-matrix-title">
    <header>
        <div>
            <h2 id="role-matrix-title">Hak akses role</h2>
            <p>Perubahan di sini juga berlaku di Role & akses. Admin selalu memiliki akses penuh.</p>
        </div>
        <label class="choice"><input type="checkbox" data-select-all> Pilih semua</label>
    </header>
    @unless ($menu->isSystem())
        @if (auth()->user()->isAdmin())
            <a class="link inline-flex gap-2 items-center text-sm mb-4" href="#tabel"><i class="fa-solid fa-table-columns"></i>Atur hak akses per kolom</a>
        @endif
        <p class="scope-note" data-scope-info @if (! $menu->ownerKey()) hidden @endif>
            <i class="fa-solid fa-user-lock" aria-hidden="true"></i>
            <span><b>Data sendiri</b> mengikuti <code>user_id</code> akun yang masuk. Jika Lihat dibatasi, Edit dan Hapus juga terbatas pada data sendiri.</span>
        </p>
        <p class="scope-note" data-scope-help @if ($menu->ownerKey()) hidden @endif>
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>Untuk membatasi akses ke data sendiri, tambahkan kolom <code>user_id</code> bertipe Relasi ke Pengguna di <a href="#tabel" class="link">Pengaturan tabel</a>.</span>
        </p>
    @endunless
    <div class="permission-table">
        <table aria-labelledby="role-matrix-title">
            <thead>
                <tr>
                    <th scope="col">Role</th>
                    @foreach (Role::ACTIONS as $label)<th scope="col">{{ $label }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    @php
                        $allowed = auth()->user()->assignableMenuActions($menu, $role);
                        $grants = $role->grants();
                        $admin = $role->id === Role::ADMIN;
                        $previous = old('access.'.$role->id);
                    @endphp
                    <tr>
                        <th scope="row">
                            <i class="fa-solid fa-{{ $admin ? 'user-shield' : 'users' }}"></i>{{ $role->name }}
                            @if ($allowed)
                                @if ($menu->exists)
                                    <input type="hidden" name="original_access[{{ $role->id }}]" value="{{ old('original_access.'.$role->id, $role->menuAccessSummary($menu)) }}">
                                    @if (! $menu->isSystem() && auth()->user()->isAdmin())
                                        <input type="hidden" name="original_columns[{{ $role->id }}]" value="{{ old('original_columns.'.$role->id, $role->columnVersion($menu)) }}">
                                    @endif
                                @endif
                                <input type="hidden" name="access[{{ $role->id }}][view]" value="0">
                            @endif
                        </th>
                        @foreach (Role::ACTIONS as $action => $label)
                            @php
                                $assigned = $admin || in_array($action.'-'.$menu->key(), $grants, true);
                                $selected = is_array($previous) ? ($previous[$action] ?? false) : $assigned;
                            @endphp
                            <td>
                                @if (! in_array($action, $menu->actions(), true))
                                    <span title="Tidak tersedia" aria-label="Tidak tersedia">—</span>
                                @elseif (! in_array($action, $allowed, true))
                                    <input type="checkbox" disabled @checked($assigned) aria-label="{{ $label }} {{ $role->name }}" title="Izin terkunci">
                                    @if ($assigned && $role->ownOnly($menu, $action))
                                        <small class="block">Data sendiri</small>
                                    @endif
                                @else
                                    <label>
                                        <input type="checkbox" name="access[{{ $role->id }}][{{ $action }}]" value="1" data-action="{{ $action }}"
                                            aria-label="{{ $label }} {{ $role->name }}" @checked($selected)>
                                    </label>
                                    @if (! $menu->isSystem() && in_array($action, Role::SCOPED_ACTIONS, true))
                                        <x-data-scope :role="$role" :menu="$menu" :group="$role->id" :action="$action" :subject="$role->name" :enabled="$selected" />
                                    @endif
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <footer>
        <span data-count aria-live="polite"></span>
        <span>Memilih tindakan lain juga mengaktifkan Lihat.</span>
    </footer>
    @if ($roles->contains('id', Role::MEMBER))
        <small>Hak akses Member juga berlaku bagi pengguna yang mendaftar sendiri.</small>
    @endif
</section>
