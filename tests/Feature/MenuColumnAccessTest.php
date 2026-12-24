<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class MenuColumnAccessTest extends TestCase
{
    use DatabaseMigrations;

    private const PRODUCT = ['name' => 'Produk', 'slug' => 'produk', 'icon' => 'box', 'section' => 'workspace', 'is_active' => 1, 'sort_order' => 10];

    private Menu $menu;

    private User $admin;

    private User $member;

    private MenuItem $item;

    private string $path;

    private array $permissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create();
        $this->actingAs($this->admin);
        $this->menu = Menu::factory()->create(self::PRODUCT + [
            'table_name' => 'products',
            'table_columns' => [
                ['key' => 'title', 'label' => 'Nama barang', 'column_name' => 'name', 'type' => 'text', 'required' => true, 'visible' => true, 'options' => []],
                ['key' => 'field_price', 'label' => 'Harga beli', 'column_name' => 'purchase_price', 'type' => 'number', 'required' => false, 'visible' => true, 'options' => []],
                Menu::DEFAULT_COLUMNS[1],
            ],
        ]);
        $this->path = '/admin/menus/'.$this->menu->id;
        $this->permissions = array_map(fn (string $action): string => $action.'-'.$this->menu->key(), $this->menu->actions());
        $this->member->role->update(['permissions' => $this->permissions]);
        $this->item = MenuItem::factory()->for($this->menu)->create(['title' => 'Laptop privat', 'field_price' => '761234', 'description' => 'Perangkat']);
    }

    private function fields(): array
    {
        return array_map(fn (array $column): array => ['options' => ''] + $column, $this->menu->fresh()->columns());
    }

    private function roleForm(array $columns): array
    {
        return ['permissions' => $this->permissions, 'column_access' => [$this->menu->key() => $columns]];
    }

    public function test_admin_only_protects_price_for_current_and_future_roles_including_direct_writes(): void
    {
        $fields = $this->fields();
        $fields[1]['admin_only'] = 1;
        $this->get($this->path.'/edit')->assertOk()->assertSee('Hak akses kolom')->assertSee('name="table_columns[1][admin_only]"', false);
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields])->assertRedirect('/admin/menus');
        $url = $this->menu->url();
        $path = $url.'/'.$this->item->id;
        $this->get($url)->assertOk()->assertSee('Harga beli')->assertSee('761234');
        $this->put($path, ['title' => 'Laptop privat', 'field_price' => 854321])->assertRedirect($url);
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'edit']))->assertSessionHasErrors('column_access');
        $role = Role::factory()->create(['permissions' => $this->permissions]);
        foreach ([$this->member->fresh(), User::factory()->for($role)->create()] as $user) {
            $this->actingAs($user);
            $this->get($url)->assertOk()->assertDontSee('Harga beli')->assertDontSee('854321')
                ->assertViewHas('items', fn ($items): bool => ! array_key_exists('purchase_price', $items->first()->getAttributes()));
            $this->get($url.'/create')->assertOk()->assertDontSee('Harga beli')->assertDontSee('field_price');
            $this->get($path.'/edit')->assertOk()->assertDontSee('Harga beli')->assertDontSee('854321');
            $this->put($path, ['title' => 'Gagal', 'field_price' => null])->assertSessionHasErrors('field_price');
            $this->post($url, ['title' => 'Gagal', 'field_price' => 123])->assertSessionHasErrors('field_price');
            $this->put($path, ['title' => 'Laptop', 'purchase_price' => 0])->assertRedirect($url);
            $this->assertDatabaseHas('products', ['id' => $this->item->id, 'name' => 'Laptop', 'purchase_price' => 854321]);
        }
        $this->post($url, ['title' => 'Tanpa harga'])->assertRedirect($url);
        $this->assertDatabaseHas('products', ['name' => 'Tanpa harga', 'purchase_price' => null]);
    }

    public function test_read_only_hidden_and_edit_modes_are_shared_between_role_and_menu_editors(): void
    {
        $key = $this->menu->key();
        $this->get('/admin/roles/2/edit')->assertOk()->assertSee('name="column_access['.$key.'][field_price]"', false)->assertSee('Hanya lihat');
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'view']))->assertRedirect('/admin/roles');
        $this->get($this->path.'/edit')->assertOk()->assertSee('name="table_columns[1][column_access][2]"', false);
        $url = $this->menu->url();
        $path = $url.'/'.$this->item->id;
        $this->actingAs($this->member->fresh())->get($url)->assertOk()->assertSee('Harga beli')->assertSee('761234');
        $this->get($path.'/edit')->assertOk()->assertSee('Hanya lihat')->assertSee('761234')->assertDontSee('name="field_price"', false);
        $this->put($path, ['title' => 'Tolak', 'field_price' => 9])->assertSessionHasErrors('field_price');
        $this->put($path, ['title' => 'Terima'])->assertRedirect($url);
        $this->assertDatabaseHas('products', ['name' => 'Terima', 'purchase_price' => 761234]);
        $fields = $this->fields();
        $fields[1]['column_access'] = [2 => 'hidden'];
        $this->actingAs($this->admin)->put($this->path, self::PRODUCT + ['table_columns' => $fields, 'original_access' => [2 => 'view,create,edit,delete'],
            'access' => [2 => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 1]]])->assertRedirect('/admin/menus');
        $this->actingAs($this->member->fresh())->get($url)->assertDontSee('761234');
        $this->actingAs($this->admin)->put('/admin/roles/2', $this->roleForm(['field_price' => 'edit']))->assertRedirect('/admin/roles');
        $this->actingAs($this->member->fresh())->put($path, ['title' => 'Normal', 'field_price' => '92000'])->assertRedirect($url);
        $this->assertDatabaseHas('products', ['purchase_price' => 92000]);
    }

    public function test_restrictions_follow_field_keys_and_are_cleaned_up_on_removal(): void
    {
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'hidden']))->assertRedirect('/admin/roles');
        $fields = $this->fields();
        $fields[1]['column_name'] = 'cost';
        $fields[1]['label'] = 'Modal';
        [$fields[1], $fields[2]] = [$fields[2], $fields[1]];
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields])->assertRedirect('/admin/menus');
        $this->assertDatabaseHas('products', ['cost' => 761234]);
        $this->actingAs($this->member->fresh())->get($this->menu->url())->assertOk()->assertSee('Perangkat')->assertDontSee('Modal')->assertDontSee('761234');
        $this->actingAs($this->admin)->delete($this->menu->url().'/'.$this->item->id)->assertRedirect();
        $this->put($this->path, self::PRODUCT + ['table_columns' => array_slice($fields, 0, 2)])->assertRedirect('/admin/menus');
        $this->assertNull(Role::findOrFail(2)->column_access);
    }

    public function test_hidden_primary_values_are_not_searchable_or_exposed_by_labels_and_relations(): void
    {
        $orders = Menu::factory()->create(['table_columns' => [
            Menu::DEFAULT_COLUMNS[0],
            ['key' => 'description', 'label' => 'Produk', 'type' => 'relation', 'source_menu_id' => $this->menu->id,
                'required' => false, 'visible' => true, 'options' => []],
        ]]);
        MenuItem::factory()->for($orders)->create(['title' => 'Pesanan', 'description' => $this->item->id]);
        $this->permissions = [...$this->permissions, 'view-'.$orders->key(), 'create-'.$orders->key()];
        $this->put('/admin/roles/2', $this->roleForm(['title' => 'hidden']))->assertRedirect('/admin/roles');
        $this->actingAs($this->member->fresh())->get($this->menu->url().'?q=absent')->assertOk()
            ->assertSee('Perangkat')->assertDontSee('Laptop privat')->assertDontSee('Nama barang')->assertDontSee('name="q"', false);
        $this->get($orders->url())->assertOk()->assertSee('Terbatas')->assertDontSee('Laptop privat');
        $this->get($orders->url().'/create')->assertOk()->assertDontSee('Laptop privat');
        $this->post($orders->url(), ['title' => 'Tolak', 'description' => $this->item->id])->assertSessionHasErrors('description');
        $this->get($this->menu->url().'/create')->assertForbidden();
        $this->post($this->menu->url(), ['title' => 'Tolak'])->assertForbidden();
        $this->put($this->menu->url().'/'.$this->item->id, ['description' => 'Ubah'])->assertRedirect();
        $this->assertDatabaseHas('products', ['name' => 'Laptop privat', 'deskripsi' => 'Ubah']);
    }

    public function test_new_columns_and_new_roles_use_stable_keys_and_ownership_stays_enforced(): void
    {
        $fields = $this->fields();
        $fields[] = ['key' => null, 'label' => 'Pemilik', 'column_name' => 'user_id', 'type' => 'relation', 'source_menu_id' => Menu::where('system_key', 'users')->value('id'),
            'required' => 0, 'visible' => 1, 'assign_creator' => 1, 'column_access' => [2 => 'hidden']];
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields, 'access' => [2 => ['view' => 1, 'create' => 1, 'edit' => 1]], 'scopes' => [2 => ['view' => 'own']]])->assertRedirect('/admin/menus');
        $owner = $this->menu->fresh()->ownerKey();
        $this->assertSame('hidden', $this->member->fresh()->role->column_access[$this->menu->key()][$owner]);
        $url = $this->menu->url();
        $this->actingAs($this->member->fresh())->post($url, ['title' => 'Buku'])->assertRedirect($url);
        $this->assertDatabaseHas('products', ['name' => 'Buku', 'user_id' => $this->member->id]);
        $this->get($url)->assertOk()->assertSee('Buku')->assertDontSee('Pemilik')->assertDontSee('Laptop privat');
        $this->get($url.'/'.$this->item->id.'/edit')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/roles', ['name' => 'Gudang'] + $this->roleForm(['field_price' => 'hidden']))->assertRedirect('/admin/roles');
        $role = Role::whereName('Gudang')->sole();
        $this->actingAs(User::factory()->for($role)->create())->get($url)->assertOk()->assertDontSee('761234');
    }

    public function test_stale_forms_cannot_restore_previously_open_column_access(): void
    {
        $version = $this->member->role->columnVersion($this->menu);
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'hidden']))->assertRedirect('/admin/roles');
        $fields = $this->fields();
        $fields[1]['column_access'] = [2 => 'edit'];
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields, 'original_columns' => [2 => $version]])
            ->assertSessionHasErrors('column_access');
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'edit']) + ['original_columns' => [$this->menu->key() => $version]])
            ->assertSessionHasErrors('column_access');
        $this->actingAs($this->member->fresh())->get($this->menu->url())->assertOk()->assertDontSee('761234');
    }

    public function test_unknown_fields_invalid_modes_and_privilege_escalation_are_rejected(): void
    {
        $key = $this->menu->key();
        $this->put('/admin/roles/2', $this->roleForm(['fake' => 'hidden']))->assertSessionHasErrors('column_access');
        $this->put('/admin/roles/2', $this->roleForm(['field_price' => 'invalid']))->assertSessionHasErrors('column_access.'.$key.'.field_price');
        $fields = $this->fields();
        $fields[1]['column_access'] = [Role::ADMIN => 'hidden'];
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields])->assertSessionHasErrors('column_access');
        $role = Role::factory()->create(['permissions' => [...$this->permissions, 'view-roles', 'create-roles', 'view-menus', 'edit-menus'],
            'column_access' => [$key => ['field_price' => 'hidden']]]);
        $actor = User::factory()->for($role)->create();
        $this->assertFalse($actor->canAssignRole($this->member->role));
        $this->actingAs($actor)->post('/admin/roles', ['name' => 'Tolak'] + $this->roleForm(['field_price' => 'edit']))->assertSessionHasErrors('column_access');
        $this->post('/admin/roles', ['name' => 'Tolak juga', 'permissions' => $this->permissions])->assertSessionHasErrors('column_access');
        $fields[1]['column_access'] = [$role->id => 'edit'];
        $this->put($this->path, self::PRODUCT + ['table_columns' => $fields])->assertSessionHasErrors('table_columns.1.column_access');
        $this->assertSame('hidden', $role->fresh()->column_access[$key]['field_price']);
    }
}
