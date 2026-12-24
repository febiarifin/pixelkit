<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class MenuTable
{
    public const IDENTIFIER = '/^[a-z][a-z0-9_]{0,62}$/D';

    public const RESERVED_COLUMNS = ['id', 'menu_id', 'created_at', 'updated_at', 'rowid', 'oid', 'menu'];

    public static function validTableName(string $name): bool
    {
        return preg_match(self::IDENTIFIER, $name) && ! str_starts_with($name, 'sqlite_')
            && ! in_array($name, [
                'users', 'roles', 'menus', 'menu_items', 'menu_item_links', 'site_settings', 'site_pages', 'migrations',
                'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
            ], true);
    }

    private static function taken(string $name): bool
    {
        return Schema::hasTable($name) || Schema::hasView($name) || Menu::where('table_name', $name)->exists();
    }

    public static function ensureAvailable(string $name): void
    {
        if (! self::validTableName($name) || self::taken($name)) {
            throw ValidationException::withMessages(['table_name' => 'Nama tabel database tidak valid, sudah dipakai, atau dicadangkan oleh sistem.']);
        }
    }

    public static function nameFor(string $slug): string
    {
        $base = 'data_'.substr(Str::slug($slug, '_'), 0, 45);
        $name = $base;
        for ($i = 2; self::taken($name); $i++) {
            $name = $base.'_'.$i;
        }

        return $name;
    }

    public static function columnName(array $column): string
    {
        if (isset($column['column_name'])) {
            $name = $column['column_name'];
            if (! preg_match(self::IDENTIFIER, $name) || in_array($name, self::RESERVED_COLUMNS, true)) {
                throw ValidationException::withMessages(['table_columns' => 'Nama kolom database tidak valid atau digunakan oleh sistem.']);
            }

            return $name;
        }

        $name = substr(Str::slug($column['label'], '_'), 0, 50);
        if ($name === '') {
            $name = 'kolom_'.substr($column['key'], -8);
        }
        if ($column['type'] === 'relation' && ! str_ends_with($name, '_id')) {
            $name .= '_id';
        }
        if (ctype_digit($name[0]) || in_array($name, self::RESERVED_COLUMNS, true)) {
            $name = 'kolom_'.$name;
        }

        return $name;
    }

    /** @return array<string, string> Stable form keys mapped to SQL column names. */
    public static function names(array $columns): array
    {
        $names = [];
        foreach ($columns as $column) {
            $name = self::columnName($column);
            if (in_array($name, $names, true)) {
                throw ValidationException::withMessages(['table_columns' => 'Nama kolom database '.$name.' digunakan lebih dari sekali. Ubah salah satu nama kolom.']);
            }
            $names[$column['key']] = $name;
        }

        return $names;
    }

    /** MySQL DDL implicitly commits, so keep it off the menu and role transaction. */
    private static function connection(): Connection
    {
        if (DB::getDriverName() === 'mysql' && DB::transactionLevel() > 0) {
            return DB::connection(DB::getDefaultConnection().'::write');
        }

        return DB::connection();
    }

    public static function hasRows(Menu $menu): bool
    {
        return self::connection()->table($menu->dataTable())->exists();
    }

    public static function drop(Menu $menu): void
    {
        self::connection()->getSchemaBuilder()->drop($menu->dataTable());
    }

    /** An optional role must be able to insert NULL even when the default is required. */
    private static function requiredInDatabase(array $column): bool
    {
        return $column['required'] && ! in_array('optional', $column['required_roles'] ?? [], true);
    }

    private static function field(Blueprint $table, string $name, array $column): ColumnDefinition
    {
        return match ($column['type']) {
            'textarea', 'select', 'file' => $table->text($name),
            'editor' => $table->longText($name),
            'number' => $table->decimal($name, 26, 8),
            'date' => $table->date($name),
            'email' => $table->string($name, 254),
            'relation' => $table->foreignId($name),
            'text' => $table->string($name, $column['key'] === 'title' ? 150 : 255),
        };
    }

    public static function addRelations(Blueprint $table, Menu $menu): void
    {
        $names = $menu->columnNames();
        foreach ($menu->relationSources() as $key => $id) {
            $source = Menu::findOrFail($id);
            $token = Str::lower((string) Str::ulid());
            $table->index($names[$key], 'idx_'.$token);
            $table->foreign($names[$key], 'fk_'.$token)->references('id')->on($source->relationTable())->restrictOnDelete();
        }
    }

    public static function create(Menu $menu, ?string $temporary = null, array $nullable = [], bool $deferRelations = false): void
    {
        $names = self::names($menu->columns());
        $schema = self::connection()->getSchemaBuilder();
        $schema->create($temporary ?? $menu->dataTable(), function (Blueprint $table) use ($menu, $names, $nullable, $deferRelations): void {
            $table->id();
            $owner = $table->foreignId('menu_id')->default($menu->id);
            if (DB::getDriverName() === 'sqlite') {
                $owner->constrained('menus')->restrictOnDelete();
            }
            foreach ($menu->columns() as $column) {
                $field = self::field($table, $names[$column['key']], $column);
                $field->nullable(! self::requiredInDatabase($column) || in_array($column['key'], $nullable, true));
            }
            $table->timestamps();
            if (! $deferRelations) {
                self::addRelations($table, $menu);
            }
        });
    }

    private static function structure(array $columns): array
    {
        return array_map(fn (array $column): array => [
            $column['key'], self::columnName($column), $column['type'], self::requiredInDatabase($column), $column['source_menu_id'] ?? null,
        ], $columns);
    }

    public static function synchronize(Menu $menu, array $before): void
    {
        $after = $menu->columns();
        $changed = self::structure($before) !== self::structure($after);
        $original = $menu->getRawOriginal('table_name');
        $previous = array_column($before, null, 'key');
        foreach ($after as $column) {
            $old = $previous[$column['key']] ?? null;
            if ($column['type'] === 'file' && ! empty($old['file_multiple']) && empty($column['file_multiple'])
                && self::connection()->table($original)->where(self::columnName($old), 'like', '[%')->exists()) {
                throw ValidationException::withMessages(['table_columns' => 'Kolom '.$column['label'].' masih memiliki beberapa file dalam satu baris. Sisakan satu file per baris sebelum menonaktifkan unggahan beberapa file.']);
            }
        }
        if ($menu->isDirty('table_name')) {
            self::ensureAvailable($menu->table_name);
        } elseif (! $changed) {
            return;
        }

        self::schemaTransaction(function () use ($menu, $before, $after, $changed, $original): void {
            $connection = self::connection();
            $table = $original;
            $old = self::names($before);
            $new = self::names($after);
            $expected = ['id', 'menu_id', ...array_values($old), 'created_at', 'updated_at'];
            if (! self::validTableName($table) || $connection->getSchemaBuilder()->getColumnListing($table) !== $expected) {
                throw ValidationException::withMessages(['table_columns' => 'Struktur fisik tabel berbeda dari pengaturan. Pembaruan dibatalkan agar data tetap aman.']);
            }
            if (! $changed) {
                $connection->getSchemaBuilder()->rename($table, $menu->dataTable());

                return;
            }
            $records = $connection->table($table);
            $previous = array_column($before, null, 'key');
            $next = array_column($after, null, 'key');

            foreach ($old as $key => $name) {
                $changed = ! isset($next[$key]) || $previous[$key]['type'] !== $next[$key]['type']
                    || ($previous[$key]['source_menu_id'] ?? null) !== ($next[$key]['source_menu_id'] ?? null);
                if ($changed && (clone $records)->whereNotNull($name)->exists()) {
                    throw ValidationException::withMessages(['table_columns' => 'Kolom '.$name.' masih berisi data. Kosongkan dulu sebelum menghapus atau mengubah tipe.']);
                }
            }

            $hasRows = $records->exists();
            foreach ($after as $column) {
                $name = $old[$column['key']] ?? null;
                if ($hasRows && self::requiredInDatabase($column) && (! $name || (clone $records)->whereNull($name)->exists())) {
                    throw ValidationException::withMessages(['table_columns' => 'Kolom '.$column['label'].' belum terisi untuk semua data. Simpan sebagai opsional, lengkapi data lama, lalu aktifkan Wajib.']);
                }
            }

            if ($connection->getDriverName() === 'mysql') {
                self::alterMySql($connection, $menu, $table, $old, $new);

                return;
            }

            $temporary = 'rebuild_'.Str::lower((string) Str::ulid());
            $sequence = DB::table('sqlite_sequence')->where('name', $table)->value('seq');
            self::create($menu, $temporary);

            $shared = array_intersect_key($new, $old);
            $to = ['id', 'menu_id', ...array_values($shared), 'created_at', 'updated_at'];
            $from = ['id', 'menu_id', ...array_map(fn (string $key): string => $old[$key], array_keys($shared)), 'created_at', 'updated_at'];
            DB::table($temporary)->insertUsing($to, (clone $records)->select($from));
            if ($records->count() !== DB::table($temporary)->count()) {
                throw new LogicException('Jumlah data hasil pemindahan tidak sesuai.');
            }

            Schema::drop($table);
            Schema::rename($temporary, $table);
            if ($sequence !== null) {
                DB::table('sqlite_sequence')->updateOrInsert(['name' => $table], ['seq' => $sequence]);
            }
            if ($table !== $menu->dataTable()) {
                Schema::rename($table, $menu->dataTable());
            }
        });
    }

    /** Combine the generated changes into one ALTER so a failed change leaves the original structure intact. */
    private static function alterMySql(Connection $connection, Menu $menu, string $name, array $old, array $new): void
    {
        $table = new Blueprint($connection, $name);
        foreach ($connection->getSchemaBuilder()->getForeignKeys($name) as $foreign) {
            if (str_starts_with($foreign['name'], 'fk_')) {
                $table->dropForeign($foreign['name']);
                $table->dropIndex('idx_'.substr($foreign['name'], 3));
            }
        }
        foreach (array_diff_key($old, $new) as $removed) {
            $table->dropColumn($removed);
        }
        $previous = 'menu_id';
        foreach ($menu->columns() as $column) {
            $key = $column['key'];
            $field = self::field($table, $old[$key] ?? $new[$key], $column);
            $field->nullable(! self::requiredInDatabase($column))->after($previous);
            if (isset($old[$key])) {
                $field->change();
                if ($old[$key] !== $new[$key]) {
                    $field->renameTo($new[$key]);
                }
            }
            $previous = $new[$key];
        }
        self::addRelations($table, $menu);
        $prefix = 'alter table '.$connection->getQueryGrammar()->wrapTable($name).' ';
        $clauses = [];
        foreach ($table->toSql() as $sql) {
            if (! str_starts_with($sql, $prefix)) {
                throw new LogicException('Perintah perubahan struktur tabel tidak didukung.');
            }
            $clauses[] = substr($sql, strlen($prefix));
        }
        if ($name !== $menu->dataTable()) {
            $clauses[] = 'rename to '.$connection->getQueryGrammar()->wrapTable($menu->dataTable());
        }
        $connection->statement($prefix.implode(', ', $clauses));
    }

    /** SQLite verifies all incoming references after the replacement table has its final name. */
    public static function schemaTransaction(Closure $work): void
    {
        if (DB::getDriverName() === 'mysql') {
            $work();

            return;
        }
        if (DB::getDriverName() !== 'sqlite') {
            throw new LogicException('Sinkronisasi tabel menu memerlukan koneksi SQLite atau MySQL.');
        }

        DB::transaction(function () use ($work): void {
            DB::statement('PRAGMA defer_foreign_keys = ON');
            try {
                $work();
                if (DB::selectOne('PRAGMA foreign_key_check')) {
                    throw new LogicException('Relasi tidak valid. Perubahan tabel dibatalkan.');
                }
            } finally {
                DB::statement('PRAGMA defer_foreign_keys = OFF');
            }
        });
    }
}
