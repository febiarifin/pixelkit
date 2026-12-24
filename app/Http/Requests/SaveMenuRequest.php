<?php

namespace App\Http\Requests;

use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\MenuTable;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveMenuRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $columns = $this->input('table_columns');
        if (is_array($columns)) {
            foreach ($columns as $index => $column) {
                $extensions = $column['file_extensions'] ?? null;
                if (is_string($extensions)) {
                    $extensions = preg_split('/[\s,;]+/', trim($extensions), flags: PREG_SPLIT_NO_EMPTY);
                }
                if (is_array($extensions) && array_is_list($extensions) && count(array_filter($extensions, 'is_string')) === count($extensions)) {
                    $extensions = array_map(fn (string $value): string => strtolower(preg_replace('/^\./', '', trim($value))), $extensions);
                    $columns[$index]['file_extensions'] = array_values(array_unique($extensions));
                }
            }
            $this->merge(['table_columns' => $columns]);
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);

            if (! $this->route('menu')?->isSystem() && $this->input('slug') === null) {
                $this->merge(['slug' => Str::slug($this->input('name'))]);
            }
        }
    }

    public function rules(): array
    {
        $menu = $this->route('menu') ?? new Menu;

        return [
            'name' => ['bail', 'required', 'string', 'max:60', Rule::unique('menus')->ignore($menu)],
            'section' => ['required', 'string', Rule::in(array_keys(Menu::SECTIONS))],
            'icon' => ['required', 'string', Rule::in(array_keys(Menu::ICONS))],
            'sort_order' => ['required', 'integer', 'between:0,9999'],
            'system_key' => ['missing'],
            'table_name' => $menu->isSystem() ? ['missing'] : ['bail', 'nullable', 'string', 'regex:'.MenuTable::IDENTIFIER],
            'slug' => $menu->isSystem() ? ['missing'] : [
                'bail', 'required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                Rule::unique('menus')->ignore($menu),
            ],
            'is_active' => $menu->isSystem() ? ['missing'] : ['required', 'boolean'],
            'per_page' => $menu->isSystem() ? ['missing'] : ['sometimes', 'integer', Rule::in(Menu::PAGE_SIZES)],
            'table_order' => $menu->isSystem() ? ['missing'] : ['sometimes', 'string', Rule::in(array_keys(Menu::TABLE_ORDERS))],
            'table_columns' => $menu->isSystem() ? ['missing'] : ['sometimes', 'required', 'array', 'list', 'max:'.Menu::MAX_COLUMNS],
            'table_columns.*' => ['array:key,label,column_name,type,required,required_roles,visible,options,source_menu_id,assign_creator,admin_only,column_access,file_extensions,file_max_mb,file_multiple'],
            'table_columns.*.file_extensions' => ['sometimes', 'bail', 'required', 'array', 'list', 'max:100'],
            'table_columns.*.file_extensions.*' => ['required', 'string', 'max:16'],
            'table_columns.*.file_max_mb' => ['sometimes', 'bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.MenuFile::serverLimitMb()],
            'table_columns.*.file_multiple' => ['sometimes', 'boolean'],
            'table_columns.*.required_roles' => $this->user()->isAdmin() ? ['sometimes', 'array'] : ['missing'],
            'table_columns.*.required_roles.*' => ['required', 'string', Rule::in(array_keys(Role::REQUIREMENTS))],
            'table_columns.*.admin_only' => $this->user()->isAdmin() ? ['sometimes', 'boolean'] : ['missing'],
            'table_columns.*.column_access' => $this->user()->isAdmin() ? ['sometimes', 'array'] : ['missing'],
            'table_columns.*.column_access.*' => ['required', 'string', Rule::in(array_keys(Role::COLUMN_MODES))],
            'table_columns.*.key' => ['nullable', 'string', Rule::in(array_column($menu->columns(), 'key'))],
            'table_columns.*.label' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'table_columns.*.column_name' => ['bail', 'nullable', 'string', 'regex:'.MenuTable::IDENTIFIER, Rule::notIn(MenuTable::RESERVED_COLUMNS)],
            'table_columns.*.assign_creator' => ['sometimes', 'boolean'],
            'table_columns.*.type' => ['required', 'string', Rule::in(array_keys(Menu::COLUMN_TYPES))],
            'table_columns.*.required' => ['required', 'boolean'],
            'table_columns.*.visible' => ['required', 'boolean'],
            'table_columns.*.options' => ['nullable', 'string', 'max:1000'],
            'table_columns.*.source_menu_id' => ['nullable', 'required_if:table_columns.*.type,relation', 'integer', 'min:1'],
            'access' => ['sometimes', 'array'],
            'access.*' => ['array:'.implode(',', $menu->actions())],
            'access.*.view' => ['required', 'boolean'],
            'access.*.*' => ['boolean'],
            'scopes' => $menu->isSystem() ? ['missing'] : ['sometimes', 'array'],
            'scopes.*' => ['array:'.implode(',', Role::SCOPED_ACTIONS)],
            'scopes.*.*' => ['required', 'string', Rule::in(['all', 'own'])],
            'original_access' => ['sometimes', 'array'],
            'original_access.*' => ['string', 'max:64'],
            'original_columns' => ['sometimes', 'array'],
            'original_columns.*' => ['string', 'size:64'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (array_diff_key($this->input('scopes', []), $this->input('access', []))) {
                $validator->errors()->add('scopes', 'Cakupan harus sesuai dengan role yang diatur.');
            }
            foreach ($this->input('access', []) as $roleId => $actions) {
                if (! is_int($roleId) || $roleId < 1) {
                    $validator->errors()->add('access', 'Role tidak valid.');
                }
                if (! $actions['view'] && array_filter($actions)) {
                    $validator->errors()->add('access', 'Aktifkan Lihat sebelum memilih tindakan lain untuk role ini.');
                }
            }

            if ($this->has('table_columns')) {
                $this->validateColumns($validator);
            }
        }];
    }

    private function validateColumns(Validator $validator): void
    {
        $columns = $this->input('table_columns');
        $primary = $columns[0];
        if (($primary['key'] ?? null) !== 'title' || $primary['type'] !== 'text' || ! $primary['required'] || ! $primary['visible']) {
            $validator->errors()->add('table_columns', 'Kolom pertama harus berupa teks utama, wajib secara default dan selalu tampil.');
        }

        $menu = $this->route('menu') ?? new Menu;
        $sources = $menu->availableSources($this->user());
        $original = $menu->relationSources();
        $previous = array_column($menu->columns(), null, 'key');
        $userSourceId = Menu::catalog()->get('users')?->id;
        $indexed = [];
        $roleIds = Role::pluck('id')->all();
        foreach ($columns as $index => $column) {
            $key = $column['key'] ?? '';
            if ($column['type'] === 'file') {
                foreach ($column['file_extensions'] ?? [] as $extension) {
                    if (! MenuFile::mimeTypes($extension)) {
                        $validator->errors()->add('table_columns.'.$index.'.file_extensions', 'Ekstensi '.$extension.' tidak dikenali atau tidak diizinkan untuk '.$column['label'].'.');
                    }
                }
            } elseif (array_intersect(['file_extensions', 'file_max_mb', 'file_multiple'], array_keys($column))) {
                $validator->errors()->add('table_columns', 'Pengaturan unggahan hanya berlaku untuk kolom File.');
            }
            if (array_diff(array_keys($column['required_roles'] ?? []), $roleIds)) {
                $validator->errors()->add('table_columns', 'Role untuk aturan wajib tidak ditemukan. Muat ulang pengaturan tabel.');
            }
            foreach ($column['column_access'] ?? [] as $roleId => $mode) {
                if (! is_int($roleId) || $roleId <= Role::ADMIN) {
                    $validator->errors()->add('column_access', 'Role tidak valid atau merupakan Admin.');
                }
            }
            $automatic = (bool) ($column['assign_creator'] ?? false);
            if ($automatic && ($column['type'] !== 'relation' || (int) $column['source_menu_id'] !== $userSourceId)) {
                $validator->errors()->add('table_columns', 'Pengisian akun otomatis hanya tersedia untuk relasi ke Pengguna.');
            }
            if ($column['type'] === 'relation') {
                $sourceId = (int) $column['source_menu_id'];
                $unchanged = ($original[$key] ?? null) === $sourceId && ($previous[$key]['assign_creator'] ?? false) === $automatic;
                if (! $unchanged && ! $sources->has($sourceId)) {
                    $validator->errors()->add('table_columns', 'Pilih menu sumber lain yang aktif dan dapat Anda lihat untuk kolom '.$column['label'].'.');
                }
            }
            if ($column['type'] === 'select' && ! self::options($column)) {
                $validator->errors()->add('table_columns', 'Isi pilihan untuk kolom '.$column['label'].'.');
            }
            if (! empty($column['key'])) {
                if (isset($indexed[$column['key']])) {
                    $validator->errors()->add('table_columns', 'Kolom yang sama tidak boleh dipakai dua kali.');
                }
                $indexed[$column['key']] = $column;
            }
        }

        if (! $menu->exists) {
            return;
        }

        foreach ($menu->columns() as $column) {
            $key = $column['key'];
            $new = $indexed[$key] ?? null;
            $sourceChanged = $column['type'] === 'relation' && (int) ($new['source_menu_id'] ?? 0) !== $column['source_menu_id'];
            if (! $new || $new['type'] !== $column['type'] || $sourceChanged) {
                if ($menu->columnHasData($key)) {
                    $validator->errors()->add('table_columns', 'Kolom '.$column['label'].' masih berisi data. Kosongkan sebelum menghapus, mengganti tipe, atau mengubah sumber relasi.');
                }
            } elseif ($column['type'] === 'select' && array_diff($column['options'], self::options($new)) && $menu->columnHasData($key, self::options($new))) {
                $validator->errors()->add('table_columns', 'Ada pilihan di kolom '.$column['label'].' yang masih digunakan.');
            }
        }
    }

    private static function options(array $column): array
    {
        $options = array_map('trim', explode(',', $column['options'] ?? ''));

        return array_values(array_unique(array_filter($options, fn (string $option): bool => $option !== '')));
    }

    public function menuAttributes(): array
    {
        $data = $this->safe()->except(['access', 'original_access', 'scopes', 'original_columns']);
        if (! isset($data['table_name'])) {
            unset($data['table_name']);
        }
        if (isset($data['table_columns'])) {
            $names = $this->route('menu')?->columnNames() ?? [];
            $userSourceId = Menu::catalog()->get('users')?->id;
            $before = array_column($this->route('menu')?->columns() ?? [], null, 'key');
            $data['table_columns'] = array_map(function (array $column) use ($names, $userSourceId, $before): array {
                $column['key'] ??= 'field_'.Str::lower((string) Str::ulid());
                $adminOnly = $column['admin_only'] ?? $before[$column['key']]['admin_only'] ?? false;
                $requirements = array_diff($column['required_roles'] ?? $before[$column['key']]['required_roles'] ?? [], ['default']);
                ksort($requirements);
                $relation = $column['type'] === 'relation';
                $user = $relation && (int) $column['source_menu_id'] === $userSourceId;

                return [
                    'key' => $column['key'],
                    'label' => $column['label'],
                    'column_name' => $column['column_name'] ?? $names[$column['key']] ?? ($user ? 'user_id' : MenuTable::columnName($column)),
                    'type' => $column['type'],
                    'required' => (bool) $column['required'],
                    ...($requirements ? ['required_roles' => $requirements] : []),
                    'visible' => (bool) $column['visible'],
                    ...($adminOnly ? ['admin_only' => true] : []),
                    'options' => $column['type'] === 'select' ? self::options($column) : [],
                    ...($column['type'] === 'file' ? MenuFile::settings($column + ($before[$column['key']] ?? [])) : []),
                    ...($relation ? ['source_menu_id' => (int) $column['source_menu_id']] : []),
                    ...($user && ! empty($column['assign_creator']) ? ['assign_creator' => true] : []),
                ];
            }, $data['table_columns']);
        }

        return $data;
    }

    /** @return array<int, array<string, string>> Resolve new form rows after their stable keys have been assigned. */
    public function columnAccess(Menu $menu): array
    {
        $updates = [];
        $columns = $menu->columns();
        foreach ($this->validated('table_columns', []) as $index => $column) {
            foreach ($column['column_access'] ?? [] as $roleId => $mode) {
                $updates[$roleId][$columns[$index]['key']] = $mode;
            }
        }

        return $updates;
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'Alamat menu hanya boleh berisi huruf kecil, angka, dan tanda hubung di antara kata.',
            'table_name.regex' => 'Nama tabel harus dimulai dengan huruf kecil dan hanya berisi huruf kecil, angka, atau garis bawah, maksimal 63 karakter.',
            'table_columns.*.column_name.regex' => 'Nama kolom database harus dimulai dengan huruf kecil dan hanya berisi huruf kecil, angka, atau garis bawah, maksimal 63 karakter.',
            'table_columns.*.column_name.not_in' => 'Nama kolom database ini dicadangkan oleh sistem.',
            'sort_order.between' => 'Urutan harus antara 0 dan 9999.',
            'missing' => 'Pengaturan menu bawaan ini tidak dapat diubah.',
            'table_columns.max' => 'Maksimal :max kolom per menu.',
            'table_columns.*.label.distinct' => 'Gunakan nama yang berbeda untuk setiap kolom.',
            'table_columns.*.required_roles.missing' => 'Hanya Admin yang dapat mengatur isian wajib per role.',
            'table_columns.*.required_roles.*.in' => 'Aturan wajib per role tidak valid.',
            'table_columns.*.file_extensions.required' => 'Tentukan setidaknya satu ekstensi file yang diperbolehkan.',
            'table_columns.*.file_extensions.max' => 'Masukkan maksimal 100 ekstensi per kolom.',
            'table_columns.*.file_max_mb.required' => 'Tentukan ukuran maksimal setiap file dalam MB.',
            'table_columns.*.file_max_mb.decimal' => 'Gunakan maksimal dua angka desimal untuk ukuran file.',
            'table_columns.*.file_max_mb.min' => 'Batas ukuran file minimal 0,01 MB.',
            'table_columns.*.file_max_mb.max' => 'Batas ukuran file di server ini adalah :max MB.',
            'table_columns.*.source_menu_id.required_if' => 'Pilih menu sumber untuk setiap kolom relasi.',
            'table_columns.*.source_menu_id.integer' => 'Menu sumber tidak valid.',
            'table_columns.*.source_menu_id.min' => 'Menu sumber tidak valid.',
            'access.*.array' => 'Tindakan yang dipilih tidak tersedia di menu ini.',
        ];
    }
}
