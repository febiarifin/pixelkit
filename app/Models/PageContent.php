<?php

namespace App\Models;

use Illuminate\Support\Collection;

final class PageContent
{
    private array $restricted = [];

    // A null viewer represents the public, including for an Admin previewing public content.
    public function __construct(private readonly ?User $viewer)
    {
        if (! $viewer) {
            foreach (Role::whereNotNull('column_access')->get(['column_access']) as $role) {
                foreach ($role->column_access as $menu => $columns) {
                    foreach ($columns as $key => $mode) {
                        if ($mode === 'hidden') {
                            $this->restricted[$menu][$key] = true;
                        }
                    }
                }
            }
        }
    }

    /** @return array<string, array> */
    public function fields(Menu $menu): array
    {
        if ($menu->isSystem() || ! $menu->is_active || ($this->viewer && $this->viewer->cannot('view-menu', $menu))) {
            return [];
        }
        if ($this->viewer) {
            $sources = $menu->readableSources($this->viewer);
            $columns = array_filter($menu->readableColumns($this->viewer), fn (array $column): bool => $column['type'] !== 'relation' || $sources->has($column['source_menu_id']));
        } else {
            $columns = array_filter($menu->columns(), function (array $column) use ($menu): bool {
                if (! $this->publicField($menu, $column)) {
                    return false;
                }
                if ($column['type'] !== 'relation') {
                    return true;
                }
                $source = Menu::catalog()->get('menu-'.$column['source_menu_id']);

                return $source && $source->is_active && $this->publicField($source, $source->columns()[0]);
            });
        }

        return array_column($columns, null, 'key');
    }

    private function publicField(Menu $menu, array $column): bool
    {
        return empty($column['admin_only']) && ! isset($this->restricted[$menu->key()][$column['key']])
            && $column['type'] !== 'email' && MenuTable::columnName($column) !== 'user_id';
    }

    /** @return array<int, array> */
    public function sources(): array
    {
        $result = [];
        foreach (Menu::catalog() as $menu) {
            if ($fields = $this->fields($menu)) {
                $result[$menu->id] = ['name' => $menu->name, 'fields' => array_column($fields, 'label', 'key'),
                    'types' => array_column($fields, 'type', 'key'),
                    'choices' => array_column(array_filter($fields, fn (array $column): bool => $column['type'] === 'select'), 'options', 'key'), 'rows' => route('admin.pages.rows', $menu)];
            }
        }

        return $result;
    }

    public function records(array $block): ?PageRecords
    {
        $menu = Menu::catalog()->get('menu-'.$block['menu_id']);
        if (! $menu || ! ($fields = $this->fields($menu))) {
            return null;
        }

        return new PageRecords($menu, $block, $fields, $this->viewer);
    }

    public static function forPage(SitePage $page, ?string $previewUrl = null): array
    {
        $preview = $previewUrl !== null;
        $content = new self($page->isPublic() ? null : auth()->user());
        abort_unless($page->isPublic() || $content->viewer, 403);
        $settings = SiteSetting::current();
        $base = $previewUrl ?? (request()->routeIs('home') ? route('home') : $page->url());
        $state = self::state($page);
        $record = $preview ? request()->query('record') : request()->route('record');
        $prefix = $preview ? request()->query('prefix') : request()->route('prefix');
        abort_if($record !== null && ! is_string($record), 404);
        $sections = [];
        $detail = null;
        foreach ($page->blocks as $index => $block) {
            if ($block['type'] === 'text') {
                if ($record === null) {
                    $sections[$index] = $block;
                }

                continue;
            }
            $options = $block['options'] ?? [];
            if ($record !== null && (empty($options['detail_by']) || ($options['prefix'] ?? null) !== $prefix)) {
                continue;
            }
            $data = $content->records($block)?->fetch($index, $record, $state, $base);
            if (! $data) {
                continue;
            }
            $labels = $content->labels($data['menu'], $data['items'], $data['columns']);
            $section = $block + $data + compact('options', 'labels', 'index');
            if ($record !== null) {
                $detail = $section;
                break;
            }
            $sections[$index] = $section;
        }
        abort_if($record !== null && ! $detail, 404);

        return compact('page', 'sections', 'detail', 'preview', 'base', 'state', 'settings');
    }

    /** Keep separate search and page numbers when several sections share a screen. */
    private static function state(SitePage $page): array
    {
        $state = [];
        foreach ($page->blocks as $index => $block) {
            $term = request()->query('q_'.$index);
            if (! empty($block['options']['search']) && is_string($term) && trim($term) !== '') {
                $state['q_'.$index] = mb_substr(trim($term), 0, 100);
            }
            $number = request()->query('page_'.$index);
            if (! empty($block['options']['paginate']) && is_numeric($number) && (int) $number > 1) {
                $state['page_'.$index] = min(1000000, (int) $number);
            }
        }

        return $state;
    }

    private function labels(Menu $menu, Collection $items, array $columns): array
    {
        $labels = [];
        $sources = $this->viewer ? $menu->readableSources($this->viewer) : Menu::catalog()->keyBy('id');
        foreach ($columns as $key => $column) {
            if ($column['type'] !== 'relation') {
                continue;
            }
            $source = $sources->get($column['source_menu_id']);
            $ids = $items->map(fn (MenuItem $item) => $item->columnValue($key))->filter()->unique()->all();
            $labels[$key] = $this->viewer ? $source->relationLabels($this->viewer, $ids)
                : $source->items()->whereIn('id', $ids)->toBase()->pluck($source->columnNames()['title'], 'id');
        }

        return $labels;
    }
}
