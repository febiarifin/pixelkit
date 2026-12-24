<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PageRecords
{
    private array $names;

    private array $options;

    private array $columns;

    private array $details;

    private ?string $slugKey;

    private ?string $download;

    public function __construct(
        private readonly Menu $menu,
        private readonly array $block,
        private readonly array $available,
        private readonly ?User $viewer,
    ) {
        $this->names = $menu->columnNames();
        $this->options = $block['options'] ?? [];
        $this->columns = $this->selected($block['fields']);
        $this->details = $this->selected($this->options['details'] ?? $block['fields']);
        $key = $this->options['detail_by'] ?? null;
        $this->slugKey = $key && $key !== 'id' && in_array($available[$key]['type'] ?? null, ['text', 'textarea'], true) ? $key : null;
        $file = $this->options['download'] ?? null;
        $this->download = ($available[$file]['type'] ?? null) === 'file' ? $file : null;
    }

    private function selected(array $keys): array
    {
        $columns = [];
        foreach ($keys as $key) {
            if (isset($this->available[$key])) {
                $columns[$key] = $this->available[$key];
            }
        }

        return $columns;
    }

    private function hasDetails(): bool
    {
        return $this->details && (($this->options['detail_by'] ?? null) === 'id' || $this->slugKey !== null);
    }

    /** All entry points share the same scope. Losing access to a filter must never broaden it. */
    private function query(bool $cap): ?Builder
    {
        if (! $this->columns) {
            return null;
        }
        $rows = $this->viewer ? $this->menu->visibleItems($this->viewer) : $this->menu->items();
        $query = $rows->getQuery();
        if (! empty($this->block['ids'])) {
            $query->whereKey($this->block['ids']);
        }
        foreach ($this->options['filters'] ?? [] as $filter) {
            $key = $filter['field'];
            if (! isset($this->available[$key]) || $this->available[$key]['type'] !== $filter['type']) {
                return null;
            }
            if ($filter['operator'] === 'contains') {
                $query->whereLike($this->names[$key], '%'.$filter['value'].'%');
            } else {
                $query->where($this->names[$key], $filter['operator'], $filter['value']);
            }
        }
        $order = $this->block['order'];
        if (isset($this->columns['title']) && in_array($order, ['az', 'za'], true)) {
            $query->orderBy($this->names['title'], $order === 'az' ? 'asc' : 'desc');
        }
        $query->orderBy('id', $order === 'latest' ? 'desc' : 'asc');
        if ($cap && empty($this->options['paginate'])) {
            $ids = (clone $query)->limit($this->block['limit'])->toBase()->pluck('id');
            $query->whereKey($ids->all());
        }

        return $query;
    }

    /** Resolve files with exactly the same publishing rules as their parent rows. */
    public function file(int $id, string $key, string $uuid, bool $download): array
    {
        $visible = isset($this->columns[$key]) || ($this->hasDetails() && isset($this->details[$key]));
        abort_unless(($this->available[$key]['type'] ?? null) === 'file'
            && ($download ? $this->download === $key : $visible), 404);
        $row = $this->query(true)?->find($id, ['id', 'menu_id', $this->names[$key]]);
        abort_unless($row, 404);
        $entry = MenuFile::entries($row->columnValue($key))[$uuid] ?? null;
        $path = MenuFile::path($this->menu, $key, $entry);
        abort_unless($path, 404);

        return [$path, MenuFile::name($entry)];
    }

    public function fetch(int $index, ?string $record, array $state, string $base): ?array
    {
        $searchKey = 'q_'.$index;
        $pageKey = 'page_'.$index;
        $search = $state[$searchKey] ?? '';
        $query = $this->query($record !== null || $search !== '' || $this->slugKey !== null);
        if (! $query || ($record !== null && ! $this->hasDetails())) {
            return null;
        }
        $scope = clone $query;
        $columns = $record === null ? $this->columns : $this->details;
        $keys = [...array_keys($columns), $this->download, $this->slugKey];
        $selected = ['id', 'menu_id', ...array_values(array_intersect_key($this->names, array_flip(array_filter($keys))))];
        $pagination = null;
        if ($record !== null) {
            $items = $this->single($query, $selected, $record);
        } else {
            if ($search !== '') {
                $this->search($query, $search);
            }
            if (! empty($this->options['paginate'])) {
                $pagination = $query->paginate($this->block['limit'], $selected, $pageKey, $state[$pageKey] ?? 1)
                    ->withPath($base)->appends($state)->fragment('bagian-'.$index);
                $items = $pagination->getCollection();
            } else {
                $items = $query->limit($this->block['limit'])->get($selected);
            }
        }
        $records = $this->hasDetails() ? $this->identifiers($items, $scope) : [];
        if ($record !== null && ($records[$items->first()->id] ?? null) !== $record) {
            abort(404);
        }

        return compact('columns', 'items', 'pagination', 'searchKey', 'pageKey', 'search', 'records') + [
            'menu' => $this->menu, 'download' => $this->download,
        ];
    }

    private function search(Builder $query, string $term): void
    {
        $names = [];
        foreach ($this->columns as $key => $column) {
            if (! in_array($column['type'], ['file', 'relation'], true)) {
                $names[] = $this->names[$key];
            }
        }
        if (! $names) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(function (Builder $group) use ($names, $term): void {
            foreach ($names as $name) {
                $group->orWhereLike($name, '%'.$term.'%');
            }
        });
    }

    private function single(Builder $query, array $selected, string $record): Collection
    {
        if (! $this->slugKey || preg_match('/^id-([1-9]\d{0,18})$/D', $record, $matches)) {
            $id = $matches[1] ?? $record;
            abort_unless(preg_match('/^[1-9]\d{0,18}$/D', $id), 404);
            $query->whereKey($id);
        } else {
            abort_unless(self::validSlug($record), 404);
            $query->where($this->names[$this->slugKey], $record);
        }
        $items = $query->limit(2)->get($selected);
        abort_unless($items->count() === 1, 404);

        return $items;
    }

    private static function validSlug(?string $slug): bool
    {
        return $slug !== null && strlen($slug) <= 160 && ! preg_match('/^id-\d+$/D', $slug)
            && preg_match('/^[a-zA-Z0-9]+(?:[-_][a-zA-Z0-9]+)*$/D', $slug);
    }

    /** Use an ID fallback for empty, invalid or ambiguous slugs. */
    private function identifiers(Collection $items, Builder $scope): array
    {
        if (! $this->slugKey) {
            return $items->mapWithKeys(fn (MenuItem $item): array => [$item->id => (string) $item->id])->all();
        }
        $name = $this->names[$this->slugKey];
        $slugs = $items->mapWithKeys(fn (MenuItem $item): array => [$item->id => $item->columnValue($this->slugKey)]);
        $candidates = $slugs->filter(fn (?string $slug): bool => self::validSlug($slug));
        $unique = $scope->reorder()->whereIn($name, $candidates->values()->all())->groupBy($name)
            ->havingRaw('COUNT(*) = 1')->toBase()->pluck($name)->all();

        return $slugs->map(fn (?string $slug, int $id): string => in_array($slug, $unique, true) ? $slug : 'id-'.$id)->all();
    }
}
