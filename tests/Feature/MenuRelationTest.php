<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuRelationTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = [
        'name' => 'Produk', 'slug' => 'produk', 'section' => 'workspace',
        'icon' => 'box', 'sort_order' => 20, 'is_active' => 1,
    ];

    private const PRIMARY = ['key' => 'title', 'label' => 'Nama produk', 'type' => 'text', 'required' => 1, 'visible' => 1];

    private Menu $categories;

    private MenuItem $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->categories = Menu::factory()->create(['name' => 'Kategori', 'slug' => 'kategori']);
        $this->category = MenuItem::factory()->for($this->categories)->create(['title' => 'Elektronik']);
    }

    public function test_product_uses_live_category_names_and_only_accepts_rows_from_its_source(): void
    {
        $this->get('/admin/menus/create')->assertOk()->assertSee('Relasi')->assertSee('Kategori · Judul');
        $products = $this->createProducts();
        $url = $products->url();
        $key = $products->columns()[1]['key'];
        $this->assertSame([$key => $this->categories->id], $products->relationSources());
        $outsider = MenuItem::factory()->create(['id' => 77, 'title' => 'Bukan kategori']);
        $this->get($url.'/create')->assertOk()->assertSee('Elektronik')->assertDontSee('Bukan kategori');
        $this->post($url, ['title' => 'Laptop'])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Laptop', $key => $outsider->id])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Laptop', $key => '999999'])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Laptop', $key => (string) $this->category->id])->assertRedirect($url);
        $item = $products->items()->sole();
        $this->assertArrayNotHasKey('field_values', $item->getAttributes());
        $this->assertDatabaseHas($products->dataTable(), ['nama_produk' => 'Laptop', 'kategori_produk_id' => $this->category->id]);
        $this->get($url)->assertOk()->assertSee('Elektronik')->assertSee('Laptop');
        $this->get($url.'/'.$item->id.'/edit')->assertOk()->assertSee('value="'.$this->category->id.'" selected>Elektronik', false);

        $this->put($this->categories->url().'/'.$this->category->id, ['title' => 'Perangkat elektronik'])->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Perangkat elektronik')->assertDontSee('Elektronik');
        $second = MenuItem::factory()->for($this->categories)->create(['title' => 'Peralatan kantor']);
        $this->get($url.'/create')->assertSee('Peralatan kantor');
        $this->put($url.'/'.$item->id, ['title' => 'Laptop', $key => $second->id])->assertRedirect($url);
        $this->get($url)->assertSee('Peralatan kantor')->assertDontSee('Perangkat elektronik');
    }

    public function test_menu_configuration_rejects_missing_inactive_self_and_unsupported_system_references(): void
    {
        $products = Menu::factory()->create(self::PRODUCT);
        $path = '/admin/menus/'.$products->id;
        $inactive = Menu::factory()->create(['is_active' => false]);
        $system = Menu::where('system_key', 'roles')->firstOrFail();
        $this->get($path.'/edit')->assertOk()->assertSee('Kategori · Judul')->assertDontSee('Produk · Judul')
            ->assertSee('Pengguna · Nama pengguna')->assertDontSee('Role & akses · Judul')->assertDontSee($inactive->name.' · Judul');
        $this->put($path, self::PRODUCT + ['table_columns' => [self::PRIMARY, $this->relation(null)]])
            ->assertSessionHasErrors('table_columns.1.source_menu_id');
        foreach ([$system->id, $products->id, $inactive->id, 999999] as $id) {
            $this->put($path, self::PRODUCT + ['table_columns' => [self::PRIMARY, $this->relation($id)]])
                ->assertSessionHasErrors('table_columns');
        }
        $this->assertSame([], $products->fresh()->relationSources());
    }

    public function test_deleting_or_replacing_a_source_in_use_is_blocked_until_links_are_cleared(): void
    {
        $products = $this->createProducts(false);
        $key = $products->columns()[1]['key'];
        $url = $products->url();
        $this->post($url, ['title' => 'Laptop', $key => $this->category->id])->assertRedirect($url);
        $item = $products->items()->sole();
        $this->from($this->categories->url())->delete($this->categories->url().'/'.$this->category->id)->assertSessionHasErrors('item');
        $this->assertModelExists($this->category);

        $path = '/admin/menus/'.$products->id;
        $newSource = Menu::factory()->create();
        $this->put($path, self::PRODUCT + ['table_columns' => [self::PRIMARY, $this->relation($newSource->id, $key)]])
            ->assertSessionHasErrors('table_columns');
        $this->put($path, self::PRODUCT + ['table_columns' => [self::PRIMARY]])->assertSessionHasErrors('table_columns');
        $this->put($url.'/'.$item->id, ['title' => 'Laptop', $key => ''])->assertRedirect($url);
        $this->assertNull($item->fresh()->columnValue($key));
        $this->delete($this->categories->url().'/'.$this->category->id)->assertRedirect();
        $this->assertModelMissing($this->category);
        $this->get($url.'/create')->assertOk()->assertSee('Belum ada data di');
        $this->delete('/admin/menus/'.$this->categories->id)->assertSessionHasErrors('menu');
        $this->put($path, self::PRODUCT + ['table_columns' => [self::PRIMARY]])->assertRedirect('/admin/menus');
        $this->delete('/admin/menus/'.$this->categories->id)->assertRedirect('/admin/menus');
        $this->assertModelMissing($this->categories);
    }

    public function test_access_to_products_does_not_expose_a_restricted_source_or_erase_existing_links(): void
    {
        $products = $this->createProducts();
        $key = $products->columns()[1]['key'];
        $url = $products->url();
        $this->post($url, ['title' => 'Laptop', $key => $this->category->id])->assertRedirect();
        $item = $products->items()->sole();
        $role = Role::factory()->create(['permissions' => ['view-'.$products->key(), 'create-'.$products->key(), 'edit-'.$products->key()]]);
        $user = User::factory()->for($role)->create();
        $this->actingAs($user);
        $this->get($url)->assertOk()->assertDontSee('Elektronik')->assertSee('Terbatas');
        $this->get($url.'/create')->assertOk()->assertDontSee('Elektronik')->assertSee('Pilihan tidak tersedia');
        $this->post($url, ['title' => 'Baru'])->assertSessionHasErrors($key);
        $this->post($url, ['title' => 'Baru', $key => $this->category->id])->assertSessionHasErrors($key);
        $this->get($url.'/'.$item->id.'/edit')->assertDontSee('Elektronik')->assertSee('tetap dipertahankan');
        $this->put($url.'/'.$item->id, ['title' => 'Ganti', $key => null])->assertSessionHasErrors($key);
        $this->put($url.'/'.$item->id, ['title' => 'Baru'])->assertRedirect($url);
        $this->assertSame((string) $this->category->id, $item->fresh()->columnValue($key));

        $role->update(['permissions' => [...$role->permissions, 'view-'.$this->categories->key()]]);
        $this->actingAs($user->fresh())->get($url)->assertOk()->assertSee('Elektronik');
        $this->get($url.'/create')->assertOk()->assertSee('Elektronik');
        $this->categories->update(['is_active' => false]);
        $this->get($url)->assertDontSee('Elektronik');
        $this->get($url.'/create')->assertDontSee('Elektronik');
        $this->post($url, ['title' => 'Lain', $key => $this->category->id])->assertSessionHasErrors($key);
        $this->categories->update(['is_active' => true]);
        $this->get($url)->assertSee('Elektronik');
    }

    public function test_separate_columns_can_point_to_the_same_record_and_be_cleared_independently(): void
    {
        $primary = $this->relation($this->categories->id, 'description');
        $secondary = ['label' => 'Kategori kedua', 'required' => 0] + $this->relation($this->categories->id);
        $this->post('/admin/menus', self::PRODUCT + ['table_columns' => [self::PRIMARY, $primary, $secondary]])->assertRedirect('/admin/menus');
        $products = Menu::whereSlug('produk')->firstOrFail();
        $url = $products->url();
        $key = $products->columns()[2]['key'];
        $this->post($url, ['title' => 'Laptop', 'description' => $this->category->id, $key => $this->category->id])->assertRedirect();
        $item = $products->items()->sole();
        $this->assertDatabaseHas($products->dataTable(), ['kategori_produk_id' => $this->category->id, 'kategori_kedua_id' => $this->category->id]);
        $this->put($url.'/'.$item->id, ['title' => 'Laptop', 'description' => $this->category->id, $key => null])->assertRedirect();
        $this->assertSame((string) $this->category->id, $item->fresh()->columnValue('description'));
        $this->assertNull($item->fresh()->columnValue($key));
        $this->delete($url.'/'.$item->id)->assertRedirect($url);
        $this->assertDatabaseCount($products->dataTable(), 0);
        $this->assertModelExists($this->category);
    }

    private function createProducts(bool $required = true): Menu
    {
        $column = ['required' => (int) $required] + $this->relation($this->categories->id);
        $this->post('/admin/menus', self::PRODUCT + ['table_columns' => [self::PRIMARY, $column]])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/menus');

        return Menu::whereSlug('produk')->firstOrFail();
    }

    private function relation(?int $id, ?string $key = null): array
    {
        return [
            'key' => $key, 'type' => 'relation', 'label' => 'Kategori produk',
            'required' => 1, 'visible' => 1, 'source_menu_id' => $id,
        ];
    }
}
