<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MenuTableTest extends TestCase
{
    use DatabaseMigrations;

    private const PRODUCT = [
        'name' => 'Produk', 'slug' => 'products', 'icon' => 'box', 'section' => 'workspace', 'sort_order' => 20, 'is_active' => 1,
    ];

    private const COLUMNS = [
        ['key' => 'title', 'label' => 'Nama produk', 'type' => 'text', 'visible' => 1, 'required' => 1],
        ['key' => 'description', 'label' => 'Catatan', 'type' => 'textarea', 'visible' => 0, 'required' => 0],
        ['key' => null, 'label' => 'Harga', 'type' => 'number', 'visible' => 1, 'required' => 1],
        ['key' => null, 'label' => 'Tanggal masuk', 'type' => 'date', 'visible' => 1, 'required' => 0],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_real_typed_columns_are_created_and_synchronized_by_stable_field_key(): void
    {
        $this->post('/admin/menus', self::PRODUCT + ['table_columns' => self::COLUMNS])->assertRedirect('/admin/menus');
        $menu = Menu::whereSlug('products')->firstOrFail();
        $this->assertSame('data_products', $menu->dataTable());
        $this->get('/admin/menus')->assertOk()->assertSee('data_products');
        $this->get('/admin/menus/'.$menu->id.'/edit')->assertOk()->assertSee('data_products')->assertSee('nama_produk');
        $this->assertFalse(Schema::hasTable('menu_items'));
        $this->assertFalse(Schema::hasTable('menu_item_links'));
        $this->assertSame(['id', 'menu_id', 'nama_produk', 'catatan', 'harga', 'tanggal_masuk', 'created_at', 'updated_at'], Schema::getColumnListing('data_products'));
        $this->assertSame(DB::getDriverName() === 'mysql' ? 'decimal' : 'numeric', Schema::getColumnType('data_products', 'harga'));
        $this->assertSame('date', Schema::getColumnType('data_products', 'tanggal_masuk'));
        $this->assertFalse(collect(Schema::getColumns('data_products'))->firstWhere('name', 'harga')['nullable']);
        $columns = $this->columns($menu);
        $price = $columns[2]['key'];
        $this->post($menu->url(), ['title' => 'Laptop', 'description' => 'Untuk kantor', $price => '8500.25'])->assertRedirect();
        $row = DB::table('data_products')->sole();
        $this->assertSame('Laptop', $row->nama_produk);
        $this->assertEquals(8500.25, $row->harga);

        $columns[0]['label'] = 'Nama barang';
        $columns[0]['column_name'] = 'nama_barang';
        $columns[2]['label'] = 'Harga beli';
        $columns[2]['column_name'] = 'harga_beli';
        $columns[3]['type'] = 'email';
        $columns[3]['label'] = 'Kontak';
        $columns[3]['column_name'] = 'kontak';
        [$columns[1], $columns[2]] = [$columns[2], $columns[1]];
        $columns[] = ['key' => null, 'label' => 'Jumlah', 'type' => 'number', 'visible' => 1, 'required' => 0];
        $path = '/admin/menus/'.$menu->id;
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertSame(['id', 'menu_id', 'nama_barang', 'harga_beli', 'catatan', 'kontak', 'jumlah', 'created_at', 'updated_at'], Schema::getColumnListing('data_products'));
        $this->assertSame('varchar', Schema::getColumnType('data_products', 'kontak'));
        $this->get('/admin/menus/'.$menu->id.'/edit')->assertOk()->assertSee('harga_beli');
        $this->assertDatabaseHas('data_products', ['id' => $row->id, 'nama_barang' => 'Laptop', 'harga_beli' => 8500.25, 'catatan' => 'Untuk kantor', 'created_at' => $row->created_at]);
        $this->get($menu->url().'?q=Lap')->assertOk()->assertSee('Laptop')->assertSee('8500.25');
        $this->put($menu->url().'/'.$row->id, ['title' => 'Laptop baru', $price => '9000'])->assertRedirect();
        $this->assertDatabaseHas('data_products', ['nama_barang' => 'Laptop baru', 'harga_beli' => 9000]);
        $this->put($path, self::PRODUCT + ['table_columns' => array_slice($columns, 0, 3)])->assertRedirect();
        $this->assertFalse(Schema::hasColumn('data_products', 'kontak'));
        $this->assertFalse(Schema::hasColumn('data_products', 'jumlah'));
        $this->put($path, ['slug' => 'baru'] + self::PRODUCT)->assertRedirect();
        $this->get('/menu/baru')->assertOk()->assertSee('Laptop baru');
        $this->assertSame('data_products', $menu->fresh()->dataTable());
        $this->delete($path)->assertSessionHasErrors('menu');
        $this->delete('/menu/baru/'.$row->id)->assertRedirect();
        $this->delete($path)->assertRedirect('/admin/menus');
        $this->assertFalse(Schema::hasTable('data_products'));
    }

    public function test_tables_with_overlapping_ids_stay_isolated_and_real_foreign_keys_survive_a_source_rebuild(): void
    {
        $categories = Menu::factory()->create(['name' => 'Kategori', 'slug' => 'kategori']);
        $category = MenuItem::factory()->for($categories)->create(['title' => 'Elektronik']);
        $columns = [self::COLUMNS[0], ['key' => null, 'label' => 'Kategori', 'type' => 'relation', 'source_menu_id' => $categories->id, 'required' => 1, 'visible' => 1]];
        $this->post('/admin/menus', self::PRODUCT + ['table_columns' => $columns])->assertRedirect();
        $products = Menu::whereSlug('products')->firstOrFail();
        $key = $products->columns()[1]['key'];
        $this->post($products->url(), ['title' => 'Radio', $key => $category->id])->assertRedirect();
        $item = $products->items()->sole();
        $this->assertSame($item->id, $category->id);
        $this->assertDatabaseHas('data_products', ['kategori_id' => $category->id, 'nama_produk' => 'Radio']);
        $fk = collect(Schema::getForeignKeys('data_products'))->firstWhere('foreign_table', 'data_kategori');
        $this->assertSame(['kategori_id'], $fk['columns']);
        $this->assertSame('restrict', $fk['on_delete']);
        $this->put($products->url().'/'.$item->id, ['title' => 'TV', $key => $category->id])->assertRedirect();
        $this->assertSame('Elektronik', $category->fresh()->title);
        $columns = $this->columns($categories);
        $columns[0]['label'] = 'Nama kategori';
        $columns[0]['column_name'] = 'nama_kategori';
        $data = $categories->only(array_keys(self::PRODUCT));
        $this->put('/admin/menus/'.$categories->id, $data + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertDatabaseHas('data_kategori', ['nama_kategori' => 'Elektronik']);
        $this->get($products->url())->assertOk()->assertSee('TV')->assertSee('Elektronik');
        $columns = $this->columns($products);
        $columns[1]['label'] = 'Jenis produk';
        $columns[1]['column_name'] = 'jenis_produk_id';
        $columns[] = ['key' => null, 'label' => 'Stok', 'type' => 'number', 'required' => 0, 'visible' => 1];
        $this->put('/admin/menus/'.$products->id, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertDatabaseHas('data_products', ['jenis_produk_id' => $category->id, 'nama_produk' => 'TV']);
        $fk = collect(Schema::getForeignKeys('data_products'))->firstWhere('foreign_table', 'data_kategori');
        $this->assertSame(['jenis_produk_id'], $fk['columns']);
        $this->assertReferencesEnforced();
    }

    public function test_an_existing_table_can_add_a_relation_and_remove_it_only_after_clearing_values(): void
    {
        $categories = Menu::factory()->create(['slug' => 'kategori']);
        $category = MenuItem::factory()->for($categories)->create();
        $this->post('/admin/menus', self::PRODUCT)->assertRedirect('/admin/menus');
        $products = Menu::whereSlug('products')->firstOrFail();
        $path = '/admin/menus/'.$products->id;
        $item = MenuItem::factory()->for($products)->create(['title' => 'Buku']);
        $columns = $this->columns($products);
        $columns[] = ['key' => null, 'label' => 'Kategori', 'type' => 'relation', 'source_menu_id' => $categories->id, 'visible' => 1, 'required' => 1];
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertSessionHasErrors('table_columns');
        $this->assertFalse(Schema::hasColumn('data_products', 'kategori_id'));
        $columns[2]['required'] = 0;
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $columns = $this->columns($products->refresh());
        $key = $columns[2]['key'];
        $this->put($products->url().'/'.$item->id, ['title' => 'Buku', $key => $category->id])->assertRedirect($products->url());
        $this->assertDatabaseHas('data_products', ['id' => $item->id, 'kategori_id' => $category->id]);
        $columns[2]['required'] = 1;
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertFalse(collect(Schema::getColumns('data_products'))->firstWhere('name', 'kategori_id')['nullable']);
        $withoutRelation = array_slice($columns, 0, 2);
        $this->put($path, self::PRODUCT + ['table_columns' => $withoutRelation])->assertSessionHasErrors('table_columns');
        $columns[2]['required'] = 0;
        $this->put($path, self::PRODUCT + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->put($products->url().'/'.$item->id, ['title' => 'Buku', $key => null])->assertRedirect($products->url());
        $this->put($path, self::PRODUCT + ['table_columns' => $withoutRelation])->assertRedirect('/admin/menus');
        $this->assertFalse(Schema::hasColumn('data_products', 'kategori_id'));
        $this->assertDatabaseHas('data_products', ['id' => $item->id, 'judul' => 'Buku']);
        $this->assertFalse(collect(Schema::getForeignKeys('data_products'))->contains('foreign_table', 'data_kategori'));
        $this->assertReferencesEnforced();
    }

    public function test_invalid_changes_are_atomic_and_identifiers_cannot_overwrite_other_tables(): void
    {
        Schema::create('data_products', fn (Blueprint $table) => $table->id());
        $this->post('/admin/menus', self::PRODUCT + ['table_name' => 'users'])->assertSessionHasErrors('table_name');
        $this->post('/admin/menus', self::PRODUCT)->assertRedirect();
        $menu = Menu::whereSlug('products')->firstOrFail();
        $this->assertSame('data_products_2', $menu->dataTable());
        $this->assertSame(['id'], Schema::getColumnListing('data_products'));
        $item = MenuItem::factory()->for($menu)->create(['title' => 'Satu']);
        $columns = $this->columns($menu);
        $columns[0]['label'] = 'Nama Produk';
        $columns[1]['label'] = 'Nama-Produk';
        $columns[0]['column_name'] = $columns[1]['column_name'] = 'nama_produk';
        $this->put('/admin/menus/'.$menu->id, ['name' => 'Ganti', 'table_columns' => $columns, 'access' => [Role::MEMBER => ['view' => 1]]] + self::PRODUCT)
            ->assertSessionHasErrors('table_columns');
        $this->assertSame('Produk', $menu->fresh()->name);
        $this->assertSame('Satu', $item->fresh()->title);
        $this->assertNotContains('view-'.$menu->key(), Role::findOrFail(Role::MEMBER)->grants());
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertReferencesEnforced();
    }

    public function test_legacy_migration_and_rollback_preserve_data_and_references(): void
    {
        $migration = require database_path('migrations/2026_12_20_142309_move_menu_items_to_dedicated_tables.php');
        $migration->down();
        $sourceId = DB::table('menus')->insertGetId(['name' => 'Kategori', 'slug' => 'kategori', 'section' => 'workspace', 'icon' => 'tags']);
        $columns = [Menu::DEFAULT_COLUMNS[0], Menu::DEFAULT_COLUMNS[1],
            ['key' => 'field_price', 'label' => 'Harga', 'type' => 'number', 'required' => true, 'visible' => true, 'options' => []],
            ['key' => 'field_category', 'label' => 'Kategori', 'type' => 'relation', 'required' => true, 'visible' => true, 'options' => [], 'source_menu_id' => $sourceId],
        ];
        $targetId = DB::table('menus')->insertGetId(self::PRODUCT + ['table_columns' => json_encode($columns)]);
        DB::table('menu_items')->insert(['id' => 42, 'menu_id' => $sourceId, 'title' => 'Elektronik']);
        DB::table('menu_items')->insert(['id' => 51, 'menu_id' => $targetId, 'title' => 'Radio', 'description' => 'FM', 'field_values' => '{"field_price":"42.5"}']);
        DB::table('menu_item_links')->insert(['item_id' => 51, 'source_item_id' => 42, 'column_key' => 'field_category']);
        $migration->up();
        $this->assertDatabaseHas('data_products', ['id' => 51, 'judul' => 'Radio', 'deskripsi' => 'FM', 'harga' => 42.5, 'kategori_id' => 42]);
        $this->get('/menu/products')->assertOk()->assertSee('Elektronik')->assertSee('Radio');
        $migration->down();
        $product = DB::table('menu_items')->where('menu_id', $targetId)->sole();
        $source = DB::table('menu_items')->where('menu_id', $sourceId)->sole();
        $this->assertEquals(42.5, json_decode($product->field_values, true)['field_price']);
        $this->assertDatabaseHas('menu_item_links', ['item_id' => $product->id, 'source_item_id' => $source->id, 'column_key' => 'field_category']);
        $migration->up();
        $this->assertReferencesEnforced();
    }

    public function test_database_names_are_independent_and_renaming_a_referenced_table_keeps_links(): void
    {
        $columns = self::COLUMNS;
        $columns[0]['column_name'] = 'product_name';
        $columns[2]['column_name'] = 'cost';
        $this->post('/admin/menus', self::PRODUCT + ['table_name' => 'products', 'table_columns' => $columns])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/menus');
        $menu = Menu::whereSlug('products')->sole();
        $columns = $this->columns($menu);
        $this->post($menu->url(), ['title' => 'Radio', $columns[2]['key'] => 25])->assertRedirect($menu->url());
        $row = $menu->items()->sole();
        $path = '/admin/menus/'.$menu->id;
        $this->get($path.'/edit')->assertOk()->assertSee('value="products"', false)->assertSee('value="product_name"', false);
        $columns[0]['label'] = 'Nama barang';
        $columns[2]['label'] = 'Harga beli';
        unset($columns[2]['column_name']);
        $this->put($path, ['name' => 'Barang', 'slug' => 'barang', 'table_columns' => $columns] + self::PRODUCT)->assertRedirect('/admin/menus');
        $this->assertDatabaseHas('products', ['id' => $row->id, 'product_name' => 'Radio', 'cost' => 25]);
        $this->get('/menu/barang')->assertOk()->assertSee('Harga beli')->assertSee('Radio')->assertDontSee('product_name');

        $target = Menu::factory()->create(['table_name' => 'orders', 'table_columns' => [
            Menu::DEFAULT_COLUMNS[0],
            ['key' => 'description', 'label' => 'Barang', 'column_name' => 'product_ref', 'type' => 'relation',
                'source_menu_id' => $menu->id, 'required' => true, 'visible' => true, 'options' => []],
        ]]);
        $this->post($target->url(), ['title' => 'Pesanan 1', 'description' => $row->id])->assertRedirect($target->url());
        $this->put($path, self::PRODUCT + ['table_name' => 'stock'])->assertRedirect('/admin/menus');
        $this->assertFalse(Schema::hasTable('products'));
        $this->assertTrue(collect(Schema::getForeignKeys('orders'))->contains('foreign_table', 'stock'));

        $columns[0]['column_name'] = 'item_name';
        $columns[2]['column_name'] = 'purchase_price';
        $this->put($path, self::PRODUCT + ['table_name' => 'inventory_items', 'table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertFalse(Schema::hasTable('stock'));
        $this->assertDatabaseHas('inventory_items', ['id' => $row->id, 'item_name' => 'Radio', 'purchase_price' => 25]);
        $this->assertTrue(collect(Schema::getForeignKeys('orders'))->contains('foreign_table', 'inventory_items'));
        $this->get($target->url())->assertOk()->assertSee('Radio');
        $this->delete('/menu/products/'.$row->id)->assertSessionHasErrors('item');
        $this->assertReferencesEnforced();
    }

    public function test_unsafe_reserved_or_occupied_identifiers_cannot_replace_data(): void
    {
        $this->post('/admin/menus', self::PRODUCT + ['table_name' => 'catalog'])->assertRedirect('/admin/menus');
        $menu = Menu::whereSlug('products')->sole();
        $path = '/admin/menus/'.$menu->id;
        $item = MenuItem::factory()->for($menu)->create(['title' => 'Asli']);
        Schema::create('occupied', fn (Blueprint $table) => $table->id());
        foreach (['users', 'menus', 'occupied', 'sqlite_test', 'menu_items', '2abc', 'a.b', 'a-b', 'test;drop', str_repeat('a', 64)] as $name) {
            $this->put($path, self::PRODUCT + ['table_name' => $name])->assertSessionHasErrors('table_name');
        }
        $columns = $this->columns($menu);
        foreach (['id', 'menu_id', 'created_at', 'updated_at', 'rowid', 'cost price', 'a.b', '9foo', 'test"'] as $name) {
            $columns[0]['column_name'] = $name;
            $this->put($path, self::PRODUCT + ['table_name' => 'stock', 'table_columns' => $columns])
                ->assertSessionHasErrors('table_columns.0.column_name');
        }
        $this->assertSame('catalog', $menu->fresh()->dataTable());
        $this->assertDatabaseHas('catalog', ['id' => $item->id, 'judul' => 'Asli']);
        $this->assertFalse(Schema::hasTable('stock'));
        $this->assertSame(['id'], Schema::getColumnListing('occupied'));
    }

    private function assertReferencesEnforced(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->assertSame(1, DB::scalar('SELECT @@foreign_key_checks'));

            return;
        }
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame(1, DB::scalar('PRAGMA foreign_keys'));
        $this->assertSame(0, DB::scalar('PRAGMA defer_foreign_keys'));
    }

    private function columns(Menu $menu): array
    {
        return array_map(fn (array $column): array => ['options' => implode(', ', $column['options'])] + $column, $menu->columns());
    }
}
