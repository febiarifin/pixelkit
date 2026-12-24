<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'description', 'permissions', 'data_scopes', 'column_access'])]
class Role extends Model
{
    use HasFactory;

    public const ADMIN = 1;

    public const MEMBER = 2;

    public const DEFAULT_PERMISSIONS = ['view-dashboard', 'view-profile', 'edit-profile'];

    public const ACTIONS = ['view' => 'Lihat', 'create' => 'Tambah', 'edit' => 'Edit', 'delete' => 'Hapus'];

    public const SCOPED_ACTIONS = ['view', 'edit', 'delete'];

    public const COLUMN_MODES = ['edit' => 'Lihat & edit', 'view' => 'Hanya lihat', 'hidden' => 'Sembunyikan'];

    public const REQUIREMENTS = ['default' => 'Ikuti kolom', 'required' => 'Wajib', 'optional' => 'Opsional'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'data_scopes' => 'array', 'column_access' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSystem(): bool
    {
        return in_array($this->id, [self::ADMIN, self::MEMBER], true);
    }

    public function columnMode(Menu $menu, array $column): string
    {
        if ($this->id === self::ADMIN) {
            return 'edit';
        }
        if (! empty($column['admin_only'])) {
            return 'hidden';
        }

        return $this->column_access[$menu->key()][$column['key']] ?? 'edit';
    }

    public function requiresColumn(array $column): bool
    {
        return match ($column['required_roles'][$this->id] ?? 'default') {
            'required' => true,
            'optional' => false,
            default => (bool) $column['required'],
        };
    }

    public function columnVersion(Menu $menu): string
    {
        $state = [];
        foreach ($menu->columns() as $column) {
            $state[$column['key']] = [$column['admin_only'] ?? false, $this->columnMode($menu, $column),
                $column['required'], $column['required_roles'] ?? []];
        }
        ksort($state);

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    public function checkColumnVersion(Menu $menu, ?string $original): void
    {
        if ($original !== null && $original !== $this->columnVersion($menu)) {
            throw ValidationException::withMessages(['column_access' => 'Izin kolom telah berubah di halaman lain. Muat ulang halaman sebelum menyimpan kembali.']);
        }
    }

    public function canDelegateColumns(self $target, Menu $menu, string $action): bool
    {
        if ($this->id === self::ADMIN || $menu->isSystem() || $action === 'delete') {
            return true;
        }
        foreach ($menu->columns() as $column) {
            $mine = $this->columnMode($menu, $column);
            $theirs = $target->columnMode($menu, $column);
            if (($mine === 'hidden' && $theirs !== 'hidden')
                || ($action !== 'view' && $mine !== 'edit' && $theirs === 'edit')) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> Restrictions follow stable field keys across label and SQL name changes. */
    public function resolveColumnAccess(Menu $menu, array $requested, array $actions, User $actor): array
    {
        $columns = array_column($menu->columns(), null, 'key');
        if (($requested && $menu->isSystem()) || array_diff_key($requested, $columns)) {
            throw ValidationException::withMessages(['column_access' => 'Kolom tidak dikenal. Muat ulang pengaturan hak akses.']);
        }
        $current = $this->column_access[$menu->key()] ?? [];
        $limits = array_intersect_key($current, $columns);
        foreach ($requested as $key => $mode) {
            if (! empty($columns[$key]['admin_only'])) {
                throw ValidationException::withMessages(['column_access' => 'Kolom khusus Admin tidak dapat diberikan kepada role lain.']);
            }
            if ($mode === 'edit') {
                unset($limits[$key]);
            } else {
                $limits[$key] = $mode;
            }
        }

        $proposed = clone $this;
        $proposed->column_access = [$menu->key() => $limits];
        foreach ($actions as $action) {
            if (! $actor->role->canDelegateColumns($proposed, $menu, $action)) {
                throw ValidationException::withMessages(['column_access' => 'Hak akses kolom pada '.$menu->name.' melebihi izin Anda.']);
            }
        }

        return $limits;
    }

    public function setColumnAccess(Menu $menu, array $limits): void
    {
        $all = $this->column_access ?? [];
        if ($limits) {
            $all[$menu->key()] = $limits;
        } else {
            unset($all[$menu->key()]);
        }
        $this->column_access = $all ?: null;
    }

    public function ownOnly(Menu $menu, string $action): bool
    {
        if ($this->id === self::ADMIN || $menu->isSystem() || ! in_array($action, self::SCOPED_ACTIONS, true)) {
            return false;
        }

        $scopes = $this->data_scopes[$menu->key()] ?? [];

        return ($scopes['view'] ?? null) === 'own' || ($scopes[$action] ?? null) === 'own';
    }

    /** @return array<string, string> Only restrictions are persisted. Existing grants default to all rows. */
    public function resolveScopes(Menu $menu, array $actions, array $requested, User $actor): array
    {
        if (array_diff(array_keys($requested), $actions) || ($requested && $menu->isSystem())) {
            throw ValidationException::withMessages(['scopes' => 'Pilih cakupan hanya untuk tindakan yang diaktifkan pada menu data.']);
        }

        $scopes = [];
        foreach (self::SCOPED_ACTIONS as $action) {
            if (! in_array($action, $actions, true)) {
                continue;
            }
            $scope = $requested[$action] ?? ($this->ownOnly($menu, $action) ? 'own' : 'all');
            if (isset($scopes['view'])) {
                if (($requested[$action] ?? null) === 'all') {
                    throw ValidationException::withMessages(['scopes' => 'Cakupan Edit dan Hapus tidak boleh lebih luas dari Lihat.']);
                }
                $scope = 'own';
            }
            if ($scope === 'own') {
                if ($menu->ownerKey() === null) {
                    throw ValidationException::withMessages(['scopes' => 'Tambahkan kolom user_id bertipe Relasi ke Pengguna di menu '.$menu->name.' untuk memakai Data sendiri.']);
                }
                $scopes[$action] = 'own';
            } elseif ($actor->role->ownOnly($menu, $action)) {
                throw ValidationException::withMessages(['scopes' => 'Anda tidak dapat memberikan cakupan data yang lebih luas dari izin Anda.']);
            }
        }

        return $scopes;
    }

    public static function accessSummary(array $actions, array $scopes): string
    {
        $summary = [];
        foreach (array_keys(self::ACTIONS) as $action) {
            if (in_array($action, $actions, true)) {
                $summary[] = $action.(($scopes[$action] ?? null) === 'own' ? ':own' : '');
            }
        }

        return implode(',', $summary) ?: 'none';
    }

    public function menuAccessSummary(Menu $menu): string
    {
        $grants = $this->grants();
        $actions = array_filter($menu->actions(), fn (string $action): bool => in_array($action.'-'.$menu->key(), $grants, true));

        return self::accessSummary($actions, $this->data_scopes[$menu->key()] ?? []);
    }

    /** @param list<string> $actions */
    public function setMenuAccess(Menu $menu, array $actions, array $scopes = []): void
    {
        $keys = array_map(fn (string $action): string => $action.'-'.$menu->key(), $menu->actions());
        $selected = array_map(fn (string $action): string => $action.'-'.$menu->key(), $actions);
        $previous = $this->permissions ?? [];

        $allScopes = $this->data_scopes ?? [];
        if ($scopes) {
            $allScopes[$menu->key()] = $scopes;
        } else {
            unset($allScopes[$menu->key()]);
        }

        $this->update([
            'permissions' => [...array_diff($previous, $keys), ...$selected],
            'data_scopes' => $allScopes ?: null,
        ]);
    }

    /** @return list<string> */
    public static function permissionKeys(): array
    {
        $keys = [];
        foreach (Menu::catalog() as $key => $menu) {
            foreach ($menu->actions() as $action) {
                $keys[] = $action.'-'.$key;
            }
        }

        return $keys;
    }

    /** @return list<string> */
    public function grants(): array
    {
        if ($this->id === self::ADMIN) {
            return self::permissionKeys();
        }

        $grants = array_fill_keys($this->permissions ?? [], true);

        return array_values(array_filter(self::permissionKeys(), static function (string $key) use ($grants): bool {
            [, $menu] = explode('-', $key, 2);

            return isset($grants['view-'.$menu], $grants[$key]);
        }));
    }
}
