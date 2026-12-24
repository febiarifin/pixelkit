<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveMenuRequest;
use App\Models\Menu;
use App\Models\MenuTable;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(): View
    {
        return view('menus.index', ['menus' => Menu::catalog()->groupBy('section')]);
    }

    public function create(): View
    {
        return $this->form(new Menu([
            'section' => 'workspace',
            'icon' => 'folder',
            'sort_order' => min(9999, Menu::catalog()->where('section', 'workspace')->max('sort_order') + 10),
            'is_active' => true,
        ]));
    }

    public function store(SaveMenuRequest $request): RedirectResponse
    {
        $this->save($request, new Menu);

        return to_route('admin.menus.index')->with('success', 'Menu, pengaturan tabel, dan hak akses berhasil disimpan.');
    }

    public function edit(Menu $menu): View
    {
        return $this->form($menu);
    }

    private function form(Menu $menu): View
    {
        $roles = auth()->user()->can('view-roles') ? Role::orderBy('id')->get() : collect();

        $sources = $menu->availableSources(auth()->user());

        return view('menus.form', compact('menu', 'roles', 'sources'));
    }

    public function update(SaveMenuRequest $request, Menu $menu): RedirectResponse
    {
        $this->save($request, $menu);

        return to_route('admin.menus.index')->with('success', 'Pengaturan menu berhasil diperbarui.');
    }

    private function save(SaveMenuRequest $request, Menu $menu): void
    {
        DB::transaction(function () use ($request, $menu): void {
            if ($menu->exists) {
                $current = Menu::lockForUpdate()->findOrFail($menu->id);
                if ($current->table_name !== $menu->table_name || $current->columns() !== $menu->columns()) {
                    throw ValidationException::withMessages(['table_columns' => 'Struktur tabel berubah. Muat ulang formulir sebelum menyimpan kembali.']);
                }
            }
            $access = $request->validated('access', []);
            $before = array_column($menu->columns(), 'key');
            $menu->fill($request->menuAttributes());
            $columns = $request->columnAccess($menu);
            $roleIds = array_keys($access + $columns);
            $removed = array_diff($before, array_column($menu->columns(), 'key'));
            $roles = Role::whereKey($roleIds)
                ->when($menu->exists && $removed, fn ($query) => $query->orWhereNotNull('column_access->'.$menu->key()))
                ->orderBy('id')->lockForUpdate()->get();
            if (array_diff($roleIds, $roles->modelKeys())) {
                throw ValidationException::withMessages(['access' => 'Daftar role telah berubah. Muat ulang halaman.']);
            }

            $scopes = [];
            $limits = [];
            foreach ($roles as $role) {
                if ($menu->exists) {
                    $role->checkColumnVersion($current, $request->validated('original_columns.'.$role->id));
                }
                $selected = array_keys(array_filter($access[$role->id] ?? []));
                $limits[$role->id] = $role->resolveColumnAccess($menu, $columns[$role->id] ?? [], $selected, $request->user());
                if (! isset($access[$role->id])) {
                    continue;
                }
                $allowed = $request->user()->assignableMenuActions($menu, $role);
                abort_if(array_diff(array_keys($access[$role->id]), $allowed) !== [], 403);
                $original = $request->validated('original_access.'.$role->id);
                $scopes[$role->id] = $role->resolveScopes($menu, $selected, $request->validated('scopes.'.$role->id, []), $request->user());
                if ($original !== null && $original === Role::accessSummary($selected, $scopes[$role->id])) {
                    unset($access[$role->id]);
                } elseif ($original !== null && $original !== $role->menuAccessSummary($menu)) {
                    throw ValidationException::withMessages(['access' => 'Izin '.$role->name.' telah berubah di halaman lain. Muat ulang halaman untuk melihat izin terbaru.']);
                }
            }

            $menu->save();
            foreach ($roles as $role) {
                $role->setColumnAccess($menu, $limits[$role->id]);
                if (isset($access[$role->id])) {
                    $role->setMenuAccess($menu, array_keys(array_filter($access[$role->id])), $scopes[$role->id]);
                } elseif ($role->isDirty('column_access')) {
                    $role->save();
                }
            }
        });
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        return DB::transaction(function () use ($menu): RedirectResponse {
            $menu = Menu::lockForUpdate()->findOrFail($menu->id);

            if ($menu->isSource()) {
                return back()->withErrors(['menu' => 'Menu ini masih menjadi sumber relasi. Lepaskan relasi di pengaturan tabel menu lain sebelum menghapusnya.']);
            }

            if (MenuTable::hasRows($menu)) {
                return back()->withErrors(['menu' => 'Menu masih berisi data. Nonaktifkan menu untuk menyembunyikannya, atau kosongkan datanya sebelum menghapus.']);
            }

            $roles = Role::whereJsonContains('permissions', 'view-'.$menu->key())
                ->orWhereNotNull('column_access->'.$menu->key())->orderBy('id')->lockForUpdate()->get();
            // A MySQL role update locks users, which must remain available when dropping a user_id foreign key.
            $menu->delete();
            foreach ($roles as $role) {
                $role->setColumnAccess($menu, []);
                $role->setMenuAccess($menu, []);
            }

            return to_route('admin.menus.index')->with('success', 'Menu dan izin terkait berhasil dihapus.');
        });
    }
}
