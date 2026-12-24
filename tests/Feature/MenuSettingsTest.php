<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const MENU = [
        'name' => 'Inventaris', 'slug' => 'inventaris', 'section' => 'workspace',
        'icon' => 'box', 'sort_order' => 20, 'is_active' => 1,
    ];

    private const COLUMNS = [
        ['key' => 'title', 'label' => 'Nama barang', 'type' => 'text', 'required' => 1, 'visible' => 1],
        ['key' => 'description', 'label' => 'Catatan', 'type' => 'textarea', 'required' => 0, 'visible' => 0],
        ['key' => null, 'label' => 'Stok', 'type' => 'number', 'required' => 1, 'visible' => 1],
        ['key' => null, 'label' => 'Status', 'type' => 'select', 'required' => 1, 'visible' => 1, 'options' => 'Tersedia, Dipinjam'],
        ['key' => null, 'label' => 'Tanggal masuk', 'type' => 'date', 'required' => 0, 'visible' => 1],
        ['key' => null, 'label' => 'Kontak', 'type' => 'email', 'required' => 0, 'visible' => 1],
    ];

    public function test_admin_configures_a_table_and_role_grants_in_the_same_form(): void
    {
        $role = Role::factory()->create(['permissions' => ['view-profile']]);
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/menus/create')->assertOk()->assertSee('Pengaturan tabel')->assertSee('Tambah kolom')
            ->assertSee('Hak akses role')->assertSee('Lihat Member')->assertDontSee('name="access[1]', false);
        $menu = $this->createMenu([Role::MEMBER => ['view' => '1'], $role->id => ['view' => '1', 'create' => '1']]);
        $this->assertSame('az', $menu->table_order);
        $this->assertSame(10, $menu->per_page);
        $this->assertCount(6, $menu->columns());
        $this->assertSame(['Tersedia', 'Dipinjam'], $menu->columns()[3]['options']);
        $this->assertSame(['view-profile', 'view-'.$menu->key(), 'create-'.$menu->key()], $role->fresh()->permissions);
        $this->assertContains('view-'.$menu->key(), Role::findOrFail(Role::MEMBER)->grants());
        $this->get('/admin/roles/'.$role->id.'/edit')->assertOk()->assertSee('Tambah Inventaris')->assertSee('create-'.$menu->key());
        $this->get('/admin/menus/'.$menu->id.'/edit')->assertOk()->assertSee('Tersedia, Dipinjam');
        $this->actingAs(User::factory()->create());
        $this->get($menu->url())->assertOk()->assertSee('Stok')->assertDontSee('Tambah data')->assertDontSee('Pengaturan tabel');
        $this->post($menu->url())->assertForbidden();
        $this->actingAs(User::factory()->for($role)->create());
        $this->get($menu->url().'/create')->assertOk()->assertSee('Catatan')->assertSee('Dipinjam')->assertSee('Tanggal masuk');
    }

    public function test_columns_validate_data_keep_zero_and_preserve_values_when_reordered_or_renamed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = $this->createMenu();
        [, , $stock, $state, $date, $email] = array_column($menu->columns(), 'key');
        $this->post($menu->url(), ['title' => 'Printer', $stock => 'banyak', $state => 'Tidak ada', $date => '2026-02-30', $email => 'salah'])
            ->assertSessionHasErrors([$stock, $state, $date, $email]);
        $this->post($menu->url(), ['title' => 'Printer'])->assertSessionHasErrors([$stock, $state]);
        $this->post($menu->url(), ['title' => 'Printer', 'description' => 'Kode internal', $stock => '0',
            $state => 'Dipinjam', $date => '2026-02-13', $email => 'staf@example.test', 'unexpected' => 'ignored',
        ])->assertRedirect($menu->url());
        $item = $menu->items()->sole();
        $this->assertSame('0', $item->columnValue($stock));
        $this->assertNull($item->columnValue('unexpected'));
        $this->get($menu->url())->assertOk()->assertSee('Dipinjam')->assertDontSee('Kode internal')->assertDontSee('Catatan');
        $this->get($menu->url().'/'.$item->id.'/edit')->assertOk()->assertSee('Kode internal')->assertSee('staf@example.test');

        $columns = $this->columnsForForm($menu);
        $columns[2]['label'] = 'Jumlah tersisa';
        [$columns[3], $columns[2]] = [$columns[2], $columns[3]];
        $this->put('/admin/menus/'.$menu->id, self::MENU + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $this->get($menu->url())->assertOk()->assertSeeInOrder(['Nama barang', 'Status', 'Jumlah tersisa', 'Dipinjam', '>0<'], false);
        $this->put($menu->url().'/'.$item->id, ['title' => 'Printer', $stock => '12.5', $state => 'Tersedia'])
            ->assertRedirect($menu->url());
        $this->assertSame('12.5', $item->fresh()->columnValue($stock));
        $this->assertSame('staf@example.test', $item->fresh()->columnValue($email));
        $this->put($menu->url().'/'.$item->id, ['title' => 'Printer', $stock => '12.5', $state => 'Tersedia', $email => ''])
            ->assertRedirect($menu->url());
        $this->assertNull($item->fresh()->columnValue($email));
    }

    public function test_nonempty_columns_and_preexisting_data_survive_schema_changes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = Menu::factory()->create(self::MENU);
        $item = MenuItem::factory()->for($menu)->create(['title' => 'Kursi', 'description' => 'Lantai dua']);
        $this->get($menu->url())->assertSee('Judul')->assertSee('Lantai dua');
        $url = '/admin/menus/'.$menu->id;
        $this->put($url, self::MENU + ['table_columns' => [self::COLUMNS[0]]])->assertSessionHasErrors('table_columns');
        $this->put($url, self::MENU + ['table_columns' => self::COLUMNS])->assertSessionHasErrors('table_columns');
        $optional = self::COLUMNS;
        $optional[2]['required'] = $optional[3]['required'] = 0;
        $this->put($url, self::MENU + ['table_columns' => $optional])->assertRedirect('/admin/menus');
        $columns = $this->columnsForForm($menu->fresh());
        $this->assertSame('Lantai dua', $item->fresh()->description);
        $this->put($menu->url().'/'.$item->id, ['title' => 'Kursi', $columns[2]['key'] => '2', $columns[3]['key'] => 'Dipinjam'])
            ->assertRedirect($menu->url());
        $columns[2]['required'] = $columns[3]['required'] = 1;
        $this->put($url, self::MENU + ['table_columns' => $columns])->assertRedirect('/admin/menus');
        $changed = $columns;
        $changed[2]['type'] = 'date';
        $this->put($url, self::MENU + ['table_columns' => $changed])->assertSessionHasErrors('table_columns');
        $changed = $columns;
        $changed[3]['options'] = 'Tersedia';
        $this->put($url, self::MENU + ['table_columns' => $changed])->assertSessionHasErrors('table_columns');
        $this->put($url, self::MENU + ['table_columns' => array_slice($columns, 0, 2)])->assertSessionHasErrors('table_columns');
        $this->put($url, self::MENU + ['table_columns' => array_slice($columns, 0, 4)])->assertRedirect('/admin/menus');
        $this->assertCount(4, $menu->fresh()->columns());
    }

    public function test_access_can_be_changed_and_revoked_from_either_direction_without_touching_other_permissions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $role = Role::factory()->create(['name' => 'Gudang', 'permissions' => ['view-profile']]);
        $menu = $this->createMenu([$role->id => ['view' => 1, 'edit' => 1]]);
        $path = '/admin/menus/'.$menu->id;
        $this->put('/admin/roles/'.$role->id, ['name' => 'Gudang', 'permissions' => ['view-profile', 'view-'.$menu->key(), 'delete-'.$menu->key()]])
            ->assertRedirect('/admin/roles');
        $this->get($path.'/edit')->assertOk()->assertSee('aria-label="Hapus Gudang" checked', false)
            ->assertDontSee('aria-label="Edit Gudang" checked', false);
        $this->put($path, self::MENU + ['access' => [$role->id => ['view' => '0']]])->assertRedirect('/admin/menus');
        $this->assertSame(['view-profile'], $role->fresh()->permissions);
        $this->actingAs(User::factory()->for($role)->create())->get($menu->url())->assertForbidden();
    }

    public function test_saving_an_open_table_form_does_not_restore_a_revoked_permission(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = $this->createMenu([Role::MEMBER => ['view' => 1, 'edit' => 1]]);
        $path = '/admin/menus/'.$menu->id;
        $this->get($path.'/edit')->assertSee('name="original_access[2]" value="view,edit"', false);
        $this->put('/admin/roles/2', ['permissions' => ['view-profile']])->assertRedirect('/admin/roles');
        $form = self::MENU + ['original_access' => [2 => 'view,edit'], 'per_page' => 25];
        $this->put($path, $form + ['access' => [2 => ['view' => 1, 'edit' => 1]]])->assertRedirect('/admin/menus');
        $this->assertSame(25, $menu->fresh()->per_page);
        $this->put($path, $form + ['access' => [2 => ['view' => 1, 'delete' => 1]]])->assertSessionHasErrors('access');
        $this->assertSame(['view-profile'], Role::findOrFail(2)->permissions);
        $this->put($path, self::MENU + ['original_access' => [2 => 'none'], 'access' => [2 => ['view' => 1]]])->assertRedirect('/admin/menus');
        $this->assertSame(['view-profile', 'view-'.$menu->key()], Role::findOrFail(2)->permissions);
    }

    public function test_access_and_table_configuration_are_guarded_for_built_in_menus(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = Menu::where('system_key', 'settings')->firstOrFail();
        $url = '/admin/menus/'.$menu->id;
        $data = $menu->only(['name', 'icon', 'section', 'sort_order']);
        $this->get($url.'/edit')->assertOk()->assertSee('Hak akses role')->assertDontSee('Pengaturan tabel')->assertDontSee('Tambah Member');
        $this->put($url, $data + ['table_columns' => self::COLUMNS])->assertSessionHasErrors('table_columns');
        $this->put($url, $data + ['access' => [Role::ADMIN => ['view' => 0]]])->assertForbidden();
        $this->put($url, $data + ['access' => [Role::MEMBER => ['view' => 1, 'create' => 1]]])->assertSessionHasErrors('access.2');
        $this->put($url, $data + ['access' => [Role::MEMBER => ['view' => 0, 'edit' => 1]]])->assertSessionHasErrors('access');
        $this->put($url, $data + ['access' => [Role::MEMBER => ['view' => 1]]])->assertRedirect('/admin/menus');
        $this->actingAs(User::factory()->create())->get('/admin/settings')->assertOk()->assertDontSee('Simpan perubahan');
    }

    public function test_menu_editors_cannot_give_themselves_or_others_unowned_access(): void
    {
        $menu = Menu::factory()->create(self::MENU);
        $target = Role::factory()->create(['permissions' => []]);
        $actorRole = Role::factory()->create(['permissions' => ['view-menus', 'edit-menus', 'create-menus']]);
        $actor = User::factory()->for($actorRole)->create();
        $this->actingAs($actor);
        $path = '/admin/menus/'.$menu->id;
        $this->get($path.'/edit')->assertOk()->assertDontSee('Hak akses role');
        $this->put($path, ['name' => 'Baru', 'access' => [$target->id => ['view' => 1]]] + self::MENU)->assertForbidden();
        $this->assertSame('Inventaris', $menu->fresh()->name);
        $actorRole->update(['permissions' => [...$actorRole->permissions, 'view-roles', 'edit-roles', 'view-'.$menu->key()]]);
        $this->actingAs($actor->fresh());
        foreach ([$actorRole->id, Role::ADMIN, Role::MEMBER] as $id) {
            $this->put($path, self::MENU + ['access' => [$id => ['view' => 1]]])->assertForbidden();
        }
        $this->put($path, self::MENU + ['access' => [$target->id => ['view' => 1, 'edit' => 1]]])->assertForbidden();
        $this->put($path, self::MENU + ['access' => [$target->id => ['view' => 1]]])->assertRedirect('/admin/menus');
        $this->assertSame(['view-'.$menu->key()], $target->fresh()->permissions);
    }

    public function test_arbitrary_and_duplicate_fields_and_unknown_roles_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $columns = self::COLUMNS;
        $columns[1]['key'] = 'menu_id';
        $columns[2]['label'] = 'CATATAN';
        $columns[4]['type'] = 'html';
        $this->post('/admin/menus', self::MENU + ['table_columns' => $columns, 'per_page' => 999, 'table_order' => 'invalid'])
            ->assertSessionHasErrors(['table_columns.1.key', 'table_columns.2.label', 'table_columns.4.type', 'per_page', 'table_order']);
        $columns = self::COLUMNS;
        $columns[3]['options'] = ' , ';
        $this->post('/admin/menus', self::MENU + ['table_columns' => $columns])->assertSessionHasErrors('table_columns');
        $this->post('/admin/menus', self::MENU + ['access' => [9999 => ['view' => 1]]])->assertSessionHasErrors('access');
        $this->assertDatabaseMissing('menus', ['name' => 'Inventaris']);
    }

    public function test_sort_pagination_and_search_are_limited_to_the_selected_menu(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = Menu::factory()->create(['per_page' => 10, 'table_order' => 'az']);
        foreach (range(12, 1) as $number) {
            MenuItem::factory()->for($menu)->create(['title' => sprintf('Buku %02d', $number)]);
        }
        MenuItem::factory()->create(['title' => 'Buku 00']);
        $this->get($menu->url())->assertSeeInOrder(['Buku 01', 'Buku 10'])->assertDontSee('Buku 11')->assertDontSee('Buku 00');
        $this->get($menu->url().'?page=2')->assertSee('Buku 12')->assertDontSee('Buku 10');
        $this->get($menu->url().'?q=Buku%2003')->assertSee('Buku 03')->assertDontSee('Buku 01');
    }

    private function createMenu(array $access = []): Menu
    {
        $this->post('/admin/menus', self::MENU + [
            'table_columns' => self::COLUMNS, 'per_page' => '10', 'table_order' => 'az', 'access' => $access,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/menus');

        return Menu::whereSlug('inventaris')->firstOrFail();
    }

    private function columnsForForm(Menu $menu): array
    {
        return array_map(fn (array $column): array => ['options' => implode(', ', $column['options'])] + $column, $menu->columns());
    }
}
