<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MenuUserRelationTest extends TestCase
{
    use DatabaseMigrations;

    private const ARTICLE = [
        'name' => 'Artikel', 'slug' => 'berita', 'table_name' => 'articles', 'section' => 'workspace',
        'icon' => 'book', 'sort_order' => 20, 'is_active' => 1,
    ];

    private User $admin;

    private Menu $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->users = Menu::where('system_key', 'users')->firstOrFail();
    }

    private function fields(bool $automatic = false): array
    {
        return [
            ['key' => 'title', 'label' => 'Judul artikel', 'column_name' => 'headline', 'type' => 'text', 'required' => 1, 'visible' => 1],
            ['key' => null, 'label' => 'Penulis', 'type' => 'relation', 'source_menu_id' => $this->users->id,
                'assign_creator' => $automatic, 'visible' => 1, 'required' => 1],
        ];
    }

    private function createArticles(bool $automatic = false): Menu
    {
        $this->post('/admin/menus', self::ARTICLE + ['table_columns' => $this->fields($automatic)])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/menus');

        return Menu::whereSlug('berita')->sole();
    }

    public function test_user_choices_are_live_and_referenced_accounts_are_protected(): void
    {
        $author = User::factory()->create(['name' => 'Citra Lestari']);
        $this->get('/admin/menus/create')->assertOk()->assertSee('Pengguna · Nama pengguna')
            ->assertSee('Nama tabel database')->assertSee('Nama kolom database')->assertSee('Isi otomatis');
        $menu = $this->createArticles();
        $key = $menu->columns()[1]['key'];
        $this->assertSame('user_id', $menu->columnNames()[$key]);
        $foreign = collect(Schema::getForeignKeys('articles'))->firstWhere('foreign_table', 'users');
        $this->assertSame(['user_id'], $foreign['columns']);
        $this->assertSame(['id'], $foreign['foreign_columns']);
        $this->assertSame('restrict', $foreign['on_delete']);
        $this->get($menu->url().'/create')->assertOk()->assertSee('Citra Lestari')->assertDontSee($author->email);
        $this->post($menu->url(), ['title' => 'Berita'])->assertSessionHasErrors($key);
        $this->post($menu->url(), ['title' => 'Berita', $key => 99999])->assertSessionHasErrors($key);
        $this->post($menu->url(), ['title' => 'Berita', $key => $author->id])->assertRedirect($menu->url());
        $this->assertDatabaseHas('articles', ['user_id' => $author->id, 'headline' => 'Berita']);
        $author->update(['name' => 'Citra Putri']);
        $this->get($menu->url())->assertOk()->assertSee('Citra Putri')->assertDontSee('Citra Lestari');
        $row = $menu->items()->sole();
        $this->get($menu->url().'/'.$row->id.'/edit')->assertOk()->assertSee('selected>Citra Putri', false);
        $this->from('/admin/users')->delete('/admin/users/'.$author->id)->assertSessionHasErrors('user');
        $this->assertModelExists($author);
        $this->put($menu->url().'/'.$row->id, ['title' => 'Baru', $key => $this->admin->id])->assertRedirect($menu->url());
        $this->delete('/admin/users/'.$author->id)->assertRedirect('/admin/users');
        $this->assertModelMissing($author);
    }

    public function test_manual_author_requires_view_users_and_cannot_be_forged_or_erased_by_editors(): void
    {
        $author = User::factory()->create(['name' => 'Penulis Terbatas']);
        $menu = $this->createArticles();
        $key = $menu->columns()[1]['key'];
        $this->post($menu->url(), ['title' => 'Jurnal', $key => $author->id])->assertRedirect($menu->url());
        $row = $menu->items()->sole();
        $role = Role::factory()->create(['permissions' => ['view-'.$menu->key(), 'edit-'.$menu->key(), 'create-'.$menu->key(), 'view-menus', 'create-menus']]);
        $editor = User::factory()->for($role)->create();
        $this->actingAs($editor)->get($menu->url())->assertOk()->assertSee('Terbatas')->assertDontSee($author->name);
        $this->get('/admin/menus/create')->assertOk()->assertDontSee('Pengguna · Nama pengguna');
        $this->post('/admin/menus', ['name' => 'Produk', 'slug' => 'produk', 'table_name' => 'products', 'table_columns' => $this->fields()] + self::ARTICLE)
            ->assertSessionHasErrors('table_columns');
        $this->get($menu->url().'/create')->assertOk()->assertDontSee($author->name);
        $this->post($menu->url(), ['title' => 'Test', $key => $author->id])->assertSessionHasErrors($key);
        $this->put($menu->url().'/'.$row->id, ['title' => 'Edisi', $key => null])->assertSessionHasErrors($key);
        $this->put($menu->url().'/'.$row->id, ['title' => 'Edisi'])->assertRedirect($menu->url());
        $this->assertDatabaseHas('articles', ['headline' => 'Edisi', 'user_id' => $author->id]);
        $role->update(['permissions' => [...$role->permissions, 'view-users']]);
        $this->actingAs($editor->fresh())->get($menu->url().'/create')->assertOk()->assertSee($author->name);
    }

    public function test_automatic_creator_is_assigned_server_side_once_even_without_user_list_access(): void
    {
        $menu = $this->createArticles(true);
        $key = $menu->columns()[1]['key'];
        $role = Role::factory()->create(['permissions' => ['view-'.$menu->key(), 'create-'.$menu->key()]]);
        $writer = User::factory()->for($role)->create();
        $this->actingAs($writer)->get($menu->url().'/create')->assertOk()->assertSee('Diisi otomatis')->assertDontSee($this->admin->name);
        $this->post($menu->url(), ['title' => 'Palsu', $key => $this->admin->id])->assertSessionHasErrors($key);
        $this->post($menu->url(), ['title' => 'Asli', 'user_id' => $this->admin->id])->assertRedirect($menu->url());
        $row = $menu->items()->sole();
        $this->assertDatabaseHas('articles', ['user_id' => $writer->id, 'headline' => 'Asli']);
        $this->actingAs($this->admin)->get($menu->url())->assertOk()->assertSee($writer->name);
        $this->get($menu->url().'/'.$row->id.'/edit')->assertOk()->assertSee('disabled value="'.e($writer->name).'"', false);
        $this->put($menu->url().'/'.$row->id, ['title' => 'Diedit', $key => $this->admin->id])->assertSessionHasErrors($key);
        $this->put($menu->url().'/'.$row->id, ['title' => 'Diedit'])->assertRedirect($menu->url());
        $this->assertDatabaseHas('articles', ['user_id' => $writer->id, 'headline' => 'Diedit']);
    }

    public function test_existing_product_menu_accepts_a_user_column_and_preserves_the_owner_on_rename(): void
    {
        $owner = User::factory()->create();
        $product = Menu::factory()->create(['slug' => 'products', 'name' => 'Produk']);
        $this->post($product->url(), ['title' => 'Sepeda'])->assertRedirect($product->url());
        $row = $product->items()->sole();
        $path = '/admin/menus/'.$product->id;
        $data = $product->only(['name', 'slug', 'icon', 'section', 'is_active', 'sort_order']);
        $columns = $this->fields();
        $columns[0]['label'] = 'Nama produk';
        $columns[0]['column_name'] = 'name';
        $columns[1]['label'] = 'Pemilik';
        $columns[1]['column_name'] = 'owner_id';
        $columns[1]['required'] = 0;
        $this->put($path, $data + ['table_name' => 'products', 'table_columns' => $columns])->assertRedirect('/admin/menus');
        $columns[1]['key'] = $product->fresh()->columns()[1]['key'];
        $this->put($product->url().'/'.$row->id, ['title' => 'Sepeda', $columns[1]['key'] => $owner->id])->assertRedirect($product->url());
        $this->assertDatabaseHas('products', ['owner_id' => $owner->id, 'name' => 'Sepeda']);
        $columns[1]['column_name'] = 'user_id';
        $columns[1]['required'] = 1;
        $this->put($path, $data + ['table_name' => 'store_products', 'table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->assertDatabaseHas('store_products', ['user_id' => $owner->id, 'name' => 'Sepeda']);
        $this->assertSame(['user_id'], collect(Schema::getForeignKeys('store_products'))->firstWhere('foreign_table', 'users')['columns']);
        $this->get($product->url())->assertOk()->assertSee($owner->name);
    }

    public function test_creator_assignment_cannot_target_an_unrelated_menu(): void
    {
        $fields = $this->fields(true);
        $fields[1]['source_menu_id'] = Menu::factory()->create()->id;
        $this->post('/admin/menus', self::ARTICLE + ['table_columns' => $fields])->assertSessionHasErrors('table_columns');
        $this->assertFalse(Schema::hasTable('articles'));
    }

    public function test_legacy_round_trip_preserves_custom_sql_names_and_user_references(): void
    {
        $menu = $this->createArticles(true);
        $this->post($menu->url(), ['title' => 'Berita'])->assertRedirect($menu->url());
        $migration = require database_path('migrations/2026_12_20_142309_move_menu_items_to_dedicated_tables.php');
        $migration->down();
        $this->assertDatabaseCount('menu_item_links', 0);
        $migration->up();
        $this->assertSame('articles', $menu->fresh()->dataTable());
        $this->assertDatabaseHas('articles', ['headline' => 'Berita', 'user_id' => $this->admin->id]);
        $this->assertFalse(collect(Schema::getColumns('articles'))->firstWhere('name', 'user_id')['nullable']);
        $this->assertTrue(collect(Schema::getForeignKeys('articles'))->contains('foreign_table', 'users'));
    }
}
