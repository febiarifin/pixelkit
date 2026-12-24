@use('App\Models\Menu')
@use('App\Models\MenuFile')
@use('App\Models\Role')
@php
    $column = is_array($column) ? $column : [];
    $primary = $index === 0;
    $key = $primary ? 'title' : (is_string($column['key'] ?? null) ? $column['key'] : '');
    $type = $primary ? 'text' : ($column['type'] ?? 'text');
    $columnName = array_key_exists('column_name', $column) ? $column['column_name'] : ($savedNames[$key] ?? '');
    $sourceId = is_numeric($column['source_menu_id'] ?? null) ? (int) $column['source_menu_id'] : null;
    $userSource = $type === 'relation' && $sources->get($sourceId)?->isUserSource();
    $options = $column['options'] ?? '';
    $options = is_array($options) ? implode(', ', array_filter($options, 'is_string')) : $options;
    $adminOnly = ! empty($column['admin_only']);
    $extensions = array_key_exists('file_extensions', $column) ? $column['file_extensions'] : MenuFile::EXTENSIONS;
    $extensions = is_array($extensions) ? implode(', ', array_filter($extensions, 'is_string')) : $extensions;
    $maxMb = array_key_exists('file_max_mb', $column) ? $column['file_max_mb'] : MenuFile::settings([])['file_max_mb'];
@endphp
<div class="column-row" data-column>
    <input type="hidden" name="table_columns[{{ $index }}][key]" value="{{ $key }}">
    <label class="field">
        <span>Label tampilan @if ($primary)<span class="text-brand">utama</span>@endif</span>
        <input name="table_columns[{{ $index }}][label]" data-column-name value="{{ is_string($column['label'] ?? null) ? $column['label'] : '' }}" maxlength="60" placeholder="Nama kolom" required>
    </label>
    <label class="field">
        <span>Nama kolom database</span>
        <input class="font-mono" name="table_columns[{{ $index }}][column_name]" data-sql-column data-saved="{{ $savedNames[$key] ?? '' }}"
            value="{{ is_string($columnName) ? $columnName : '' }}" placeholder="{{ $savedNames[$key] ?? ($userSource ? 'user_id' : 'Otomatis') }}"
            maxlength="63" pattern="[a-z][a-z0-9_]{0,62}" autocomplete="off" spellcheck="false" aria-describedby="sql-help">
    </label>
    <label class="field">
        <span>Tipe data</span>
        @if ($primary)<input type="hidden" name="table_columns[0][type]" value="text">@endif
        <select name="table_columns[{{ $index }}][type]" data-column-type @disabled($primary)>
            @foreach (Menu::COLUMN_TYPES as $value => $label)
                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <div class="column-flags">
        @foreach (['required' => 'Wajib', 'visible' => 'Tampil'] as $flag => $title)
            <label class="choice">
                <input type="hidden" name="table_columns[{{ $index }}][{{ $flag }}]" value="{{ $primary ? 1 : 0 }}">
                <input type="checkbox" name="table_columns[{{ $index }}][{{ $flag }}]" value="1" @if ($flag === 'required') data-required-default @endif @checked($primary || ($column[$flag] ?? false)) @disabled($primary)>
                {{ $title }}
            </label>
        @endforeach
    </div>
    <div class="column-tools">
        @if ($primary)
            <i class="fa-solid fa-lock text-muted" title="Kolom utama selalu tampil dan wajib secara default"></i>
        @else
            <button class="icon-btn" type="button" data-move-up aria-label="Naikkan kolom" title="Naikkan kolom"><i class="fa-solid fa-arrow-up"></i></button>
            <button class="icon-btn" type="button" data-move-down aria-label="Turunkan kolom" title="Turunkan kolom"><i class="fa-solid fa-arrow-down"></i></button>
            <button class="icon-btn danger" type="button" data-remove-column aria-label="Hapus kolom" title="Hapus kolom"><i class="fa-solid fa-trash-can"></i></button>
        @endif
    </div>
    <div class="col-span-full" data-options @if ($type !== 'select') hidden @endif>
        <label class="field">
            <span>Pilihan, pisahkan dengan koma</span>
            <input name="table_columns[{{ $index }}][options]" value="{{ is_string($options) ? $options : '' }}" maxlength="1000" placeholder="Baru, Diproses, Selesai" @required($type === 'select')>
        </label>
    </div>
    <fieldset class="col-span-full file-settings" data-file-settings @if ($type !== 'file') hidden disabled @endif>
        <legend><i class="fa-solid fa-paperclip mr-1" aria-hidden="true"></i>Pengaturan file</legend>
        <div class="grid gap-3 sm:grid-cols-3">
            <label class="field sm:col-span-2">
                <span>Ekstensi yang diperbolehkan</span>
                <input type="text" name="table_columns[{{ $index }}][file_extensions]" value="{{ is_string($extensions) ? $extensions : '' }}"
                    placeholder="jpg, png, webp" autocomplete="off" spellcheck="false" required>
                <small>Pisahkan dengan koma, misalnya jpg, png, webp.</small>
            </label>
            <label class="field">
                <span>Maksimal per file (MB)</span>
                <input type="number" name="table_columns[{{ $index }}][file_max_mb]" value="{{ is_numeric($maxMb) ? $maxMb : '' }}"
                    min="0.01" max="{{ MenuFile::serverLimitMb() }}" step="0.01" required>
                <small>Batas server {{ MenuFile::serverLimitMb() }} MB.</small>
            </label>
        </div>
        <label class="choice mt-2">
            <input type="hidden" name="table_columns[{{ $index }}][file_multiple]" value="0">
            <input type="checkbox" name="table_columns[{{ $index }}][file_multiple]" value="1" @checked(! empty($column['file_multiple']))>
            Izinkan unggah lebih dari satu file
        </label>
    </fieldset>
    @if (auth()->user()->isAdmin())
        <details class="col-span-full column-permissions" data-field-permissions @if ($errors->hasAny(['table_columns.'.$index.'.column_access.*', 'table_columns.'.$index.'.required_roles.*'])) open @endif>
            <summary>
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                Hak akses kolom dan wajib isi
                <span class="column-status" data-column-status>{{ $adminOnly ? 'Hanya Admin' : 'Per role' }}</span>
                <i class="fa-solid fa-chevron-down ml-auto" aria-hidden="true"></i>
            </summary>
            <div class="column-permission-body">
                <label class="choice">
                    <input type="hidden" name="table_columns[{{ $index }}][admin_only]" value="0">
                    <input type="checkbox" name="table_columns[{{ $index }}][admin_only]" data-admin-only value="1" @checked($adminOnly)>
                    Hanya Admin
                </label>
                <p class="mt-2 text-sm" data-admin-note @unless ($adminOnly) hidden @endunless>
                    Kolom ini disembunyikan dari semua role lain, termasuk role baru.
                </p>
                <div class="column-permission-grid" data-role-options @if ($adminOnly) hidden @endif>
                    @foreach ($roles as $target)
                        @continue($target->id === Role::ADMIN)
                        @php
                            $mode = $column['column_access'][$target->id] ?? $target->column_access[$menu->key()][$key] ?? 'edit';
                        @endphp
                        <x-column-access :caption="$target->name" :mode="$mode" :locked="$adminOnly"
                            name="table_columns[{{ $index }}][column_access][{{ $target->id }}]" />
                    @endforeach
                </div>
                <div class="mt-4 border-t border-line pt-3">
                    <h3 class="text-sm">Wajib diisi per role</h3>
                    <p class="mt-1 text-sm">Ikuti kolom memakai centang Wajib di atas. Pilih Opsional agar role dapat melewati isian ini saat menambah atau mengedit data.</p>
                    <div class="column-permission-grid">
                        @foreach ($roles as $target)
                            <label class="column-permission">
                                <span>{{ $target->name }}</span>
                                <select name="table_columns[{{ $index }}][required_roles][{{ $target->id }}]" data-requirement @if ($target->id === Role::ADMIN) data-admin @endif>
                                    @foreach (Role::REQUIREMENTS as $value => $label)
                                        <option value="{{ $value }}" @selected(($column['required_roles'][$target->id] ?? 'default') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-3 text-sm text-amber-800" data-required-warning hidden aria-live="polite"></p>
                </div>
            </div>
        </details>
    @endif
    <div class="col-span-full" data-relation @if ($type !== 'relation') hidden @endif>
        <label class="field">
            <span><i class="fa-solid fa-link text-brand mr-1"></i> Menu sumber</span>
            <select data-source name="table_columns[{{ $index }}][source_menu_id]" @required($type === 'relation') @disabled($type !== 'relation')>
                <option value="">Pilih menu sumber</option>
                @if ($sourceId && ! $sources->has($sourceId) && ($menu->relationSources()[$key] ?? null) === $sourceId)
                    <option value="{{ $sourceId }}" @if ($menu->ownerKey() === $key) data-users @endif selected>Sumber sebelumnya tidak tersedia</option>
                @endif
                @foreach ($sources as $source)
                    <option value="{{ $source->id }}" @if ($source->isUserSource()) data-users @endif @selected($sourceId === $source->id)>{{ $source->name }} · {{ $source->isUserSource() ? 'Nama pengguna' : $source->columns()[0]['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="choice mt-3" data-creator @if (! $userSource) hidden @endif>
            <input type="checkbox" name="table_columns[{{ $index }}][assign_creator]" value="1" @checked(! empty($column['assign_creator'])) @disabled(! $userSource)>
            Isi otomatis dengan akun pembuat saat data ditambahkan. Akun tetap saat data diedit.
        </label>
        @if (! $sources->has($sourceId) && ! empty($column['assign_creator']))
            <input type="hidden" data-retain-creator value="1" name="table_columns[{{ $index }}][assign_creator]">
        @endif
        <p class="mt-2 text-sm">
            @if ($sources->isEmpty())
                Belum ada sumber yang tersedia. Buat atau aktifkan menu lain dan pastikan Anda memiliki izin Lihat.
            @else
                Berikan izin Lihat pada menu sumber untuk menampilkan dan memilih data. Pengisian otomatis tetap berfungsi tanpa izin tersebut.
            @endif
        </p>
    </div>
</div>
