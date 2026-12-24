<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveMenuItemRequest;
use App\Models\Menu;
use App\Models\MenuFile;
use App\Models\MenuImage;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MenuItemController extends Controller
{
    public function index(Request $request, Menu $menu): View
    {
        $actor = $request->user();
        $columns = collect($menu->readableColumns($actor))->where('visible', true);
        $title = $menu->readableTitle($actor) ? $menu->columnNames()['title'] : null;
        $search = $title && is_string($request->query('q')) ? trim($request->query('q')) : '';
        $fields = array_intersect_key($menu->columnNames(), $columns->keyBy('key')->all());
        if ($menu->ownerKey() && ($actor->role->ownOnly($menu, 'edit') || $actor->role->ownOnly($menu, 'delete'))) {
            $fields[$menu->ownerKey()] = 'user_id';
        }
        $query = $menu->visibleItems($actor)->select(['id', 'menu_id', ...array_values($fields)]);
        if ($search !== '') {
            $query->whereLike($title, '%'.$search.'%');
        }

        match ($menu->table_order) {
            'oldest' => $query->oldest('id'),
            'az' => $title ? $query->orderBy($title)->orderBy('id') : $query->oldest('id'),
            'za' => $title ? $query->orderByDesc($title)->orderBy('id') : $query->latest('id'),
            default => $query->latest('id'),
        };

        $items = $query->paginate($menu->per_page)->withQueryString();
        $sources = $menu->readableSources($request->user());
        $labels = [];
        foreach ($sources as $source) {
            $keys = $columns->where('source_menu_id', $source->id)->pluck('key')->all();
            $ids = $items->getCollection()->flatMap(fn (MenuItem $item): array => array_map($item->columnValue(...), $keys))
                ->filter()->unique();
            $labels[$source->id] = $ids->isEmpty() ? [] : $source->relationLabels($request->user(), $ids->all())->all();
        }

        return view('menu-items.index', compact('menu', 'items', 'search', 'sources', 'labels', 'columns', 'title'));
    }

    public function create(Menu $menu): View
    {
        return $this->form($menu, new MenuItem);
    }

    public function store(SaveMenuItemRequest $request, Menu $menu): RedirectResponse
    {
        $this->save($request, $menu, $menu->items()->make());

        return redirect($menu->url())->with('success', 'Data berhasil ditambahkan.');
    }

    public function edit(Menu $menu, MenuItem $item): View
    {
        return $this->form($menu, $item);
    }

    public function file(Request $request, Menu $menu, MenuItem $item, string $column, ?string $file = null): StreamedResponse
    {
        $field = collect($menu->columns())->firstWhere('key', $column);
        abort_unless($field && $field['type'] === 'file', 404);
        abort_if($request->user()->role->columnMode($menu, $field) === 'hidden', 403);
        $entries = MenuFile::entries($item->columnValue($column));
        $value = $file !== null ? ($entries[$file] ?? null) : (count($entries) === 1 ? reset($entries) : null);
        $path = MenuFile::path($menu, $column, $value);
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        $name = MenuFile::name($value);
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($request->routeIs('menu.file')) {
            return $disk->download($path, $name, $headers + ['Content-Type' => 'application/octet-stream']);
        }

        return MenuImage::response($path, $name, $request->boolean('thumb'));
    }

    private function form(Menu $menu, MenuItem $item): View
    {
        $actor = auth()->user();
        $sources = $menu->readableSources($actor);
        $columns = $menu->readableColumns($actor);
        $relations = collect($columns)->where('type', 'relation')->groupBy('source_menu_id');
        $options = $sources->mapWithKeys(function (Menu $source) use ($relations, $item, $menu, $actor): array {
            $columns = $relations->get($source->id);
            $automatic = $columns->every(fn (array $column): bool => $menu->assignsCreator($column, $actor)
                || $actor->role->columnMode($menu, $column) !== 'edit');
            $ids = $automatic ? $columns->pluck('key')->map($item->columnValue(...))->filter()->all() : null;

            return [$source->id => $ids === [] ? collect() : $source->relationLabels($actor, $ids)];
        });

        return view('menu-items.form', compact('menu', 'item', 'sources', 'options', 'columns'));
    }

    private function save(SaveMenuItemRequest $request, Menu $menu, MenuItem $item): void
    {
        $files = new MenuFile;
        try {
            DB::transaction(function () use ($request, $menu, $item, $files): void {
                $current = Menu::lockForUpdate()->findOrFail($menu->id);
                if ($current->table_name !== $menu->table_name || $current->columns() !== $menu->columns()) {
                    throw ValidationException::withMessages(['menu' => 'Struktur tabel berubah. Muat ulang formulir.']);
                }

                $values = $request->validated();
                if ($item->exists) {
                    $item = $current->items()->lockForUpdate()->findOrFail($item->id);
                    abort_unless($request->user()->can('edit-menu', [$current, $item]), 403);
                } else {
                    foreach ($menu->columns() as $column) {
                        if ($menu->assignsCreator($column, $request->user())) {
                            $values[$column['key']] = $request->user()->id;
                        }
                    }
                }
                foreach ($current->columns() as $column) {
                    if ($column['type'] === 'file' && $request->user()->role->columnMode($current, $column) === 'edit') {
                        $values[$column['key']] = $files->apply($current, $item, $column, $values, $request->user()->role->requiresColumn($column));
                    }
                }
                $item->forceFill($menu->toDatabaseValues($values))->save();
            });
        } catch (Throwable $exception) {
            $files->rollback();
            throw $exception;
        }
        DB::afterCommit($files->commit(...));
    }

    public function update(SaveMenuItemRequest $request, Menu $menu, MenuItem $item): RedirectResponse
    {
        $this->save($request, $menu, $item);

        return redirect($menu->url())->with('success', 'Data berhasil diperbarui.');
    }

    public function destroy(Request $request, Menu $menu, MenuItem $item): RedirectResponse
    {
        DB::transaction(function () use ($request, $menu, $item): void {
            $current = Menu::lockForUpdate()->findOrFail($menu->id);
            $record = $current->items()->lockForUpdate()->findOrFail($item->id);
            abort_unless($request->user()->can('delete-menu', [$current, $record]), 403);
            if ($current->referencesItem($record->id)) {
                throw ValidationException::withMessages(['item' => 'Data masih digunakan di menu lain. Ubah atau kosongkan relasi tersebut sebelum menghapusnya.']);
            }
            $files = [];
            foreach ($current->columns() as $column) {
                $key = $column['key'];
                if ($column['type'] === 'file') {
                    foreach (MenuFile::entries($record->columnValue($key)) as $entry) {
                        $files[] = MenuFile::path($current, $key, $entry);
                    }
                }
            }
            $record->delete();
            DB::afterCommit(fn () => MenuFile::delete($files));
        });

        return redirect($menu->url())->with('success', 'Data berhasil dihapus.');
    }
}
