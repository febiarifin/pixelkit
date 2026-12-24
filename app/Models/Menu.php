<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable(['name', 'slug', 'section', 'icon', 'sort_order', 'is_active', 'table_name', 'table_columns', 'per_page', 'table_order'])]
class Menu extends Model
{
    use HasFactory;

    public const COLUMN_TYPES = [
        'text' => 'Teks', 'textarea' => 'Teks panjang', 'editor' => 'Editor teks', 'file' => 'File',
        'number' => 'Angka',
        'date' => 'Tanggal', 'email' => 'Email', 'select' => 'Pilihan', 'relation' => 'Relasi',
    ];

    public const DEFAULT_COLUMNS = [
        ['key' => 'title', 'label' => 'Judul', 'type' => 'text', 'required' => true, 'visible' => true, 'options' => []],
        ['key' => 'description', 'label' => 'Deskripsi', 'type' => 'textarea', 'required' => false, 'visible' => true, 'options' => []],
    ];

    public const PAGE_SIZES = [10, 12, 25, 50, 100];

    public const MAX_COLUMNS = 24;

    public const TABLE_ORDERS = [
        'latest' => 'Terbaru dahulu', 'oldest' => 'Terlama dahulu',
        'az' => 'Kolom utama A–Z', 'za' => 'Kolom utama Z–A',
    ];

    public const SYSTEM = [
        'dashboard' => ['route' => 'dashboard', 'actions' => ['view']],
        'users' => ['route' => 'admin.users.index', 'actions' => ['view', 'create', 'edit', 'delete']],
        'roles' => ['route' => 'admin.roles.index', 'actions' => ['view', 'create', 'edit', 'delete']],
        'menus' => ['route' => 'admin.menus.index', 'actions' => ['view', 'create', 'edit', 'delete']],
        'pages' => ['route' => 'admin.pages.index', 'actions' => ['view', 'create', 'edit', 'delete']],
        'settings' => ['route' => 'admin.settings.edit', 'actions' => ['view', 'edit']],
        'profile' => ['route' => 'profile', 'actions' => ['view', 'edit']],
    ];

    public const SECTIONS = [
        'workspace' => 'Ruang kerja',
        'administration' => 'Administrasi',
        'account' => 'Akun',
    ];

    public const ICONS = [
        'folder' => 'Folder', 'file-lines' => 'Dokumen', 'box' => 'Produk', 'boxes-stacked' => 'Stok',
        'cart-shopping' => 'Belanja', 'store' => 'Toko', 'receipt' => 'Transaksi', 'wallet' => 'Keuangan',
        'chart-line' => 'Laporan', 'chart-pie' => 'Statistik', 'calendar-days' => 'Kalender', 'clock' => 'Waktu',
        'book' => 'Buku', 'graduation-cap' => 'Pendidikan', 'building' => 'Gedung', 'briefcase' => 'Pekerjaan',
        'table' => 'Tabel', 'list-ul' => 'Daftar', 'clipboard-check' => 'Tugas', 'tags' => 'Kategori',
        'users' => 'Grup', 'user' => 'Akun', 'shield-halved' => 'Keamanan', 'sliders' => 'Pengaturan',
        'image' => 'Gambar', 'envelope' => 'Pesan', 'bell' => 'Notifikasi', 'bullhorn' => 'Pengumuman',
    ];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean', 'per_page' => 'integer', 'table_columns' => 'array'];
    }

    /** @return list<array{key:string, label:string, column_name?:string, type:string, required:bool, required_roles?:array<int,string>, visible:bool, options:list<string>, source_menu_id?:int, assign_creator?:bool, admin_only?:bool, file_extensions?:list<string>, file_max_mb?:float, file_multiple?:bool}> */
    public function columns(): array
    {
        return $this->table_columns ?? self::DEFAULT_COLUMNS;
    }

    public function readableColumns(User $user): array
    {
        return array_values(array_filter($this->columns(), fn (array $column): bool => $user->role->columnMode($this, $column) !== 'hidden'));
    }

    public function readableTitle(User $user): bool
    {
        return $this->isUserSource() || $user->role->columnMode($this, $this->columns()[0]) !== 'hidden';
    }

    public function canFillColumns(User $user, bool $creating): bool
    {
        $writable = false;
        foreach ($this->columns() as $column) {
            if ($this->assignsCreator($column, $user)) {
                continue;
            }
            if ($user->role->columnMode($this, $column) === 'edit') {
                $writable = true;
            } elseif ($creating && $user->role->requiresColumn($column)) {
                return false;
            }
        }

        return $writable;
    }

    /** @return array<string, int> Column keys mapped to their source menu IDs. */
    public function relationSources(): array
    {
        $relations = array_filter($this->columns(), fn (array $column): bool => $column['type'] === 'relation');

        return array_column($relations, 'source_menu_id', 'key');
    }

    /** @return Collection<int, self> */
    public function availableSources(User $user): Collection
    {
        return $user->visibleMenus()
            ->reject(fn (self $source): bool => ($source->isSystem() && ! $source->isUserSource()) || $source->is($this) || ! $source->readableTitle($user))
            ->keyBy('id')->sortBy('name');
    }

    public function isUserSource(): bool
    {
        return $this->system_key === 'users';
    }

    public function ownerKey(?array $columns = null): ?string
    {
        $columns ??= $this->columns();
        foreach ($columns as $column) {
            if ($column['type'] === 'relation' && MenuTable::columnName($column) === 'user_id'
                && $column['source_menu_id'] === self::catalog()->get('users')?->id) {
                return $column['key'];
            }
        }

        return null;
    }

    public function assignsCreator(array $column, User $user): bool
    {
        return ! empty($column['assign_creator']) || (! $user->isAdmin()
            && ! empty($user->role->data_scopes[$this->key()]) && $column['key'] === $this->ownerKey());
    }

    public function visibleItems(User $user): HasMany
    {
        $items = $this->items();
        if ($user->role->ownOnly($this, 'view')) {
            if ($this->ownerKey() === null) {
                $items->whereRaw('1 = 0');
            } else {
                $items->where('user_id', $user->id);
            }
        }

        return $items;
    }

    public function relationTable(): string
    {
        return $this->isUserSource() ? (new User)->getTable() : $this->dataTable();
    }

    /** @return BaseCollection<int, string> */
    public function relationLabels(User $user, ?array $ids = null): BaseCollection
    {
        if (! $this->readableTitle($user)) {
            return collect();
        }
        $title = $this->isUserSource() ? 'name' : $this->columnNames()['title'];
        $query = $this->isUserSource() ? User::query() : $this->visibleItems($user)->getQuery();
        if ($ids !== null) {
            $query->whereKey($ids);
        } else {
            $query->orderBy($title)->orderBy('id');
        }

        return $query->toBase()->pluck($title, 'id')->map(fn (?string $label, int $id): string => $label ?? 'Data #'.$id);
    }

    /** @return Collection<int, self> */
    public function readableSources(User $user): Collection
    {
        $ids = array_column($this->readableColumns($user), 'source_menu_id');

        return $ids ? $this->availableSources($user)->whereInStrict('id', $ids) : new Collection;
    }

    public function columnHasData(string $key, ?array $except = null): bool
    {
        $path = $this->columnNames()[$key];
        $items = $this->items()->whereNotNull($path);
        if ($except !== null) {
            $items->whereNotIn($path, $except);
        }

        return $items->exists();
    }

    protected static function booted(): void
    {
        static::creating(function (self $menu): void {
            if (! $menu->isSystem()) {
                if ($menu->table_name === null) {
                    $menu->table_name = MenuTable::nameFor($menu->slug);
                } else {
                    MenuTable::ensureAvailable($menu->table_name);
                }
                $menu->columnNames();
            }
        });
        static::created(function (self $menu): void {
            if (! $menu->isSystem()) {
                MenuTable::create($menu);
            }
        });
        static::updating(function (self $menu): void {
            if ($menu->isDirty(['table_name', 'table_columns'])) {
                if ($menu->isSystem()) {
                    throw new LogicException('Tabel menu bawaan tidak dapat diubah.');
                }
                $previous = $menu->getOriginal('table_columns') ?? self::DEFAULT_COLUMNS;
                if ($menu->ownerKey($previous) !== $menu->ownerKey()
                    && Role::whereNotNull('data_scopes->'.$menu->key())->exists()) {
                    throw ValidationException::withMessages(['table_columns' => 'Kolom user_id masih dipakai untuk Data sendiri. Ubah cakupan izin role terlebih dahulu.']);
                }
                MenuTable::synchronize($menu, $previous);
            }
        });
        static::deleting(function (self $menu): void {
            if ($menu->isSystem() || MenuTable::hasRows($menu) || $menu->isSource()) {
                throw new LogicException('Tabel bawaan, terisi, atau masih digunakan tidak dapat dihapus.');
            }
            MenuTable::drop($menu);
        });
        static::saved(fn () => request()->attributes->remove('panel.menus'));
        static::deleted(fn () => request()->attributes->remove('panel.menus'));
    }

    /** @return Collection<string, self> */
    public static function catalog(): Collection
    {
        $attributes = request()->attributes;
        if (! $attributes->has('panel.menus')) {
            $menus = static::query()->orderBy('sort_order')->orderBy('id')->get()
                ->sortBy(fn (self $menu): int => array_search($menu->section, array_keys(self::SECTIONS), true))
                ->keyBy(fn (self $menu): string => $menu->key());
            $attributes->set('panel.menus', $menus);
        }

        return $attributes->get('panel.menus');
    }

    public function dataTable(): string
    {
        if ($this->isSystem() || ! MenuTable::validTableName((string) $this->table_name)) {
            throw new LogicException('Tabel data menu tidak valid.');
        }

        return $this->table_name;
    }

    /** @return array<string, string> */
    public function columnNames(): array
    {
        return MenuTable::names($this->columns());
    }

    /** @return array<string, mixed> */
    public function toDatabaseValues(array $input): array
    {
        $values = [];
        foreach ($this->columnNames() as $key => $name) {
            if (array_key_exists($key, $input)) {
                $values[$name] = $input[$key];
            }
        }

        return $values;
    }

    public function items(): HasMany
    {
        $item = (new MenuItem)->setTable($this->dataTable());

        return new HasMany($item->newQuery(), $this, $item->qualifyColumn('menu_id'), 'id');
    }

    public function isSource(): bool
    {
        return self::catalog()->contains(fn (self $other): bool => in_array($this->id, $other->relationSources(), true));
    }

    public function referencesItem(int $id): bool
    {
        foreach (self::catalog() as $other) {
            foreach ($other->relationSources() as $key => $sourceId) {
                if ($sourceId === $this->id && $other->items()->where($other->columnNames()[$key], $id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    public function key(): string
    {
        return $this->system_key ?? 'menu-'.$this->id;
    }

    /** @return list<string> */
    public function actions(): array
    {
        return self::SYSTEM[$this->system_key]['actions'] ?? array_keys(Role::ACTIONS);
    }

    public function url(): string
    {
        return $this->isSystem()
            ? route(self::SYSTEM[$this->system_key]['route'])
            : route('menu.index', $this->slug);
    }

    public function isCurrent(): bool
    {
        if (! $this->isSystem()) {
            return request()->routeIs('menu.*') && $this->is(request()->route('menu'));
        }

        return request()->routeIs('admin.'.$this->system_key.'.*', self::SYSTEM[$this->system_key]['route']);
    }
}
