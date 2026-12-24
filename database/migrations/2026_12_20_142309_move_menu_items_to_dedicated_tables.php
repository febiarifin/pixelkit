<?php

use App\Models\Menu;
use App\Models\MenuTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MenuTable::schemaTransaction(function (): void {
            Schema::table('menus', function (Blueprint $table): void {
                $table->string('table_name', 63)->nullable()->unique();
            });

            $deferRelations = DB::getDriverName() === 'mysql';
            $usersId = Menu::where('system_key', 'users')->value('id');
            $menus = Menu::whereNull('system_key')->orderBy('id')->get();
            foreach ($menus as $menu) {
                $columns = $menu->columns();
                $savedName = $columns[0]['rollback_table_name'] ?? null;
                if ($savedName !== null) {
                    MenuTable::ensureAvailable($savedName);
                    unset($columns[0]['rollback_table_name']);
                    $menu->table_columns = $columns;
                }
                $menu->table_name = $savedName ?? MenuTable::nameFor($menu->slug);
                $menu->saveQuietly();
            }

            foreach ($menus as $menu) {
                $nullable = [];
                foreach ($menu->columns() as $column) {
                    if ($column['required'] && $this->missingValues($menu, $column, $usersId)) {
                        $nullable[] = $column['key'];
                    }
                }
                MenuTable::create($menu, nullable: $nullable, deferRelations: $deferRelations);
            }

            $copied = 0;
            $linked = 0;
            foreach ($menus as $menu) {
                DB::table('menu_items')->where('menu_id', $menu->id)->chunkById(100, function (Collection $items) use ($menu, &$copied, &$linked): void {
                    $links = DB::table('menu_item_links')->whereIn('item_id', $items->pluck('id'))->get()->groupBy('item_id');
                    foreach ($items as $item) {
                        $values = json_decode($item->field_values ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                        $values['title'] = $item->title;
                        $values['description'] = $item->description;
                        foreach ($links->get($item->id, []) as $link) {
                            $sourceId = $menu->relationSources()[$link->column_key] ?? null;
                            if (! $sourceId || ! DB::table('menu_items')->where('id', $link->source_item_id)->where('menu_id', $sourceId)->exists()) {
                                throw new RuntimeException('Sumber relasi lama tidak sesuai.');
                            }
                            $values[$link->column_key] = $link->source_item_id;
                            $linked++;
                        }
                        $unmapped = array_diff_key(array_filter($values, fn (mixed $v): bool => $v !== null), $menu->columnNames());
                        if ($unmapped) {
                            throw new RuntimeException('Ada data lama tanpa kolom tujuan di menu '.$menu->name.'.');
                        }
                        DB::table($menu->dataTable())->insert([
                            'id' => $item->id, 'menu_id' => $item->menu_id,
                            ...$menu->toDatabaseValues($values),
                            'created_at' => $item->created_at, 'updated_at' => $item->updated_at,
                        ]);
                    }
                });
                $copied += DB::table($menu->dataTable())->count();
            }

            if ($copied !== DB::table('menu_items')->count() || $linked !== DB::table('menu_item_links')->count()) {
                throw new RuntimeException('Jumlah data atau relasi hasil pemindahan tidak sesuai.');
            }
            if ($deferRelations) {
                foreach ($menus as $menu) {
                    Schema::table($menu->dataTable(), fn (Blueprint $table) => MenuTable::addRelations($table, $menu));
                }
            }
            Schema::drop('menu_item_links');
            Schema::drop('menu_items');
        });
        request()->attributes->remove('panel.menus');
    }

    private function missingValues(Menu $menu, array $column, ?int $usersId): bool
    {
        $rows = DB::table('menu_items')->where('menu_id', $menu->id);
        $key = $column['key'];
        if ($column['type'] === 'relation' && $column['source_menu_id'] !== $usersId) {
            return $rows->whereNotIn('id', DB::table('menu_item_links')->select('item_id')->where('column_key', $key))->exists();
        }

        return $rows->whereNull(in_array($key, ['title', 'description'], true) ? $key : 'field_values->'.$key)->exists();
    }

    public function down(): void
    {
        MenuTable::schemaTransaction(function (): void {
            (require __DIR__.'/2026_12_20_112801_create_menu_items_table.php')->up();
            Schema::table('menu_items', function (Blueprint $table): void {
                $table->string('title', 150)->nullable()->change();
                $table->json('field_values')->nullable();
            });
            (require __DIR__.'/2026_12_20_141030_create_menu_item_links_table.php')->up();

            $menus = Menu::whereNull('system_key')->orderBy('id')->get();
            $usersId = Menu::where('system_key', 'users')->value('id');
            $ids = [];
            $links = [];
            foreach ($menus as $menu) {
                // The legacy schema has no table_name field. Keep the name with its primary column for re-migration.
                $columns = $menu->columns();
                $columns[0]['rollback_table_name'] = $menu->dataTable();
                DB::table('menus')->where('id', $menu->id)->update(['table_columns' => json_encode($columns, JSON_THROW_ON_ERROR)]);
                foreach (DB::table($menu->dataTable())->lazyById() as $row) {
                    $values = [];
                    foreach ($menu->columnNames() as $key => $name) {
                        if ($row->$name !== null) {
                            $values[$key] = (string) $row->$name;
                        }
                    }
                    foreach ($menu->relationSources() as $key => $sourceId) {
                        // User IDs stay in the row. Only menu item IDs need remapping through menu_item_links.
                        if ($sourceId !== $usersId && isset($values[$key])) {
                            $links[] = [$menu->id, $row->id, $key, $sourceId, $values[$key]];
                            unset($values[$key]);
                        }
                    }
                    $extra = array_diff_key($values, ['title' => true, 'description' => true]);
                    $ids[$menu->id][$row->id] = DB::table('menu_items')->insertGetId([
                        'menu_id' => $menu->id, 'title' => $values['title'] ?? null, 'description' => $values['description'] ?? null,
                        'field_values' => $extra ? json_encode($extra, JSON_THROW_ON_ERROR) : null,
                        'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                    ]);
                }
            }
            foreach ($links as [$menuId, $rowId, $key, $sourceId, $sourceRowId]) {
                DB::table('menu_item_links')->insert([
                    'item_id' => $ids[$menuId][$rowId],
                    'column_key' => $key,
                    'source_item_id' => $ids[$sourceId][$sourceRowId],
                ]);
            }
            $dropTables = function () use ($menus): void {
                foreach ($menus as $menu) {
                    Schema::drop($menu->dataTable());
                }
            };
            if (DB::getDriverName() === 'mysql') {
                Schema::withoutForeignKeyConstraints($dropTables);
            } else {
                $dropTables();
            }
            Schema::table('menus', function (Blueprint $table): void {
                $table->dropUnique(['table_name']);
                $table->dropColumn('table_name');
            });
        });
        request()->attributes->remove('panel.menus');
    }
};
