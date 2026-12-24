<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    private const MENU = [
        'name' => 'Daftar Inventaris', 'icon' => 'box', 'section' => 'workspace',
        'sort_order' => 20, 'is_active' => 1,
    ];

    public function test_new_menu_appears_on_every_role_form_without_granting_access(): void
    {
        $role = Role::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->get('/admin/menus')->assertOk()->assertSee('Tambah menu');
        $this->get('/admin/menus/create')->assertOk()->assertSee('Ikon Font Awesome');
        $this->post('/admin/menus', self::MENU)->assertRedirect('/admin/menus');
        $menu = Menu::whereSlug('daftar-inventaris')->firstOrFail();
        $this->get('/admin/menus')->assertOk()->assertSeeInOrder(['Dashboard', $menu->name, 'Pengguna']);
        $this->get('/admin/roles')->assertOk()->assertSee($menu->name);
        $this->get($menu->url())->assertOk()->assertSee('Tambah data');

        foreach (['create', '2/edit', $role->id.'/edit'] as $path) {
            $form = $this->get('/admin/roles/'.$path)->assertOk();
            foreach (Role::ACTIONS as $action => $label) {
                $form->assertSee('value="'.$action.'-'.$menu->key().'"', false);
                $form->assertSee($label.' '.$menu->name);
                $this->assertTrue($admin->can($action.'-menu', $menu));
            }
        }

        foreach ([User::factory()->create(), User::factory()->for($role)->create()] as $user) {
            $this->actingAs($user);
            $this->get('/dashboard')->assertOk()->assertDontSee($menu->name);
            $this->get($menu->url())->assertForbidden();
            $this->post($menu->url(), ['title' => 'Laptop'])->assertForbidden();
            $this->get('/admin/menus')->assertForbidden();
        }

        $this->actingAs($admin);
        $this->put('/admin/roles/2', ['permissions' => ['view-dashboard', 'view-'.$menu->key()]])
            ->assertRedirect('/admin/roles');
        $this->actingAs(User::factory()->create());
        $this->get('/dashboard')->assertOk()->assertSee($menu->url())->assertSee($menu->name);
        $this->get($menu->url())->assertOk()->assertDontSee('Tambah data');
    }

    public function test_rename_and_deactivation_preserve_permissions_and_change_access_immediately(): void
    {
        $menu = Menu::factory()->create();
        $admin = User::factory()->admin()->create();
        $role = Role::factory()->create(['permissions' => ['view-'.$menu->key(), 'create-'.$menu->key()]]);
        $user = User::factory()->for($role)->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($menu->url());
        $this->get('/no-access')->assertRedirect($menu->url());

        $this->actingAs($admin);
        $url = '/admin/menus/'.$menu->id;
        $this->get($url.'/edit')->assertOk()->assertSee($menu->slug);
        $this->patch($url, self::MENU + ['slug' => 'inventaris'])->assertRedirect('/admin/menus');
        $this->actingAs($user);
        $this->get($menu->url())->assertNotFound();
        $this->get('/menu/inventaris')->assertOk()->assertSee('Tambah data')->assertSee(self::MENU['name']);
        $this->get('/login')->assertRedirect('/menu/inventaris');

        $this->actingAs($admin);
        $this->put($url, ['is_active' => 0, 'slug' => 'inventaris'] + self::MENU)->assertRedirect('/admin/menus');
        $this->get('/admin/roles/'.$role->id.'/edit')->assertOk()->assertSee('Nonaktif')->assertSee('view-'.$menu->key());
        $this->get('/dashboard')->assertDontSee('/menu/inventaris');
        foreach ([$admin, $user] as $account) {
            $this->actingAs($account);
            $this->get('/menu/inventaris')->assertForbidden();
            $this->post('/menu/inventaris', ['title' => 'Laptop'])->assertForbidden();
        }
        $this->get('/no-access')->assertOk();
        $this->actingAs($admin)->put($url, self::MENU + ['slug' => 'inventaris'])->assertRedirect('/admin/menus');
        $this->actingAs($user)->get('/menu/inventaris')->assertOk()->assertSee('Tambah data');
        $this->assertSame($role->permissions, $role->fresh()->grants());
    }

    public function test_menu_deletion_protects_data_and_only_removes_related_grants(): void
    {
        $menu = Menu::factory()->create();
        $other = Menu::factory()->create();
        $item = MenuItem::factory()->for($menu)->create();
        $permissions = ['view-dashboard', 'view-'.$other->key()];
        $role = Role::factory()->create(['permissions' => [...$permissions, 'view-'.$menu->key(), 'edit-'.$menu->key()]]);
        $this->actingAs(User::factory()->admin()->create());
        $path = '/admin/menus/'.$menu->id;
        $this->from('/admin/menus')->delete($path)->assertSessionHasErrors('menu');
        $this->assertModelExists($menu);
        $this->assertModelExists($item);
        $this->delete($menu->url().'/'.$item->id)->assertRedirect($menu->url());
        $this->delete($path)->assertRedirect('/admin/menus');
        $this->assertModelMissing($menu);
        $this->assertModelExists($other);
        $this->assertSame($permissions, $role->fresh()->permissions);
        $this->get('/admin/roles/2/edit')->assertDontSee('view-'.$menu->key());
        $this->get($menu->url())->assertNotFound();
        $this->post('/admin/menus', ['slug' => $menu->slug] + self::MENU)->assertRedirect('/admin/menus');
        $this->actingAs(User::factory()->for($role)->create())->get($menu->url())->assertForbidden();
    }

    public function test_built_in_destinations_and_menu_fields_are_protected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $menu = Menu::where('system_key', 'menus')->firstOrFail();
        $path = '/admin/menus/'.$menu->id;
        $this->get($path.'/edit')->assertOk()->assertDontSee('name="is_active"', false);
        $this->delete($path)->assertForbidden();
        $this->put($path, ['slug' => 'baru', 'is_active' => 0] + self::MENU)
            ->assertSessionHasErrors(['slug', 'is_active']);
        $this->put($path, ['name' => 'Navigasi', 'icon' => 'table', 'section' => 'administration', 'sort_order' => 5])
            ->assertRedirect('/admin/menus');
        $this->get('/dashboard')->assertOk()->assertSee('Navigasi')->assertSee('/admin/menus');
        $this->assertTrue($menu->fresh()->is_active);
        $this->post('/admin/menus', [
            'slug' => '../admin/users', 'system_key' => 'users', 'icon' => 'foo bar',
            'section' => 'other', 'sort_order' => -1,
        ] + self::MENU)->assertSessionHasErrors(['slug', 'system_key', 'icon', 'section', 'sort_order']);
        $this->post('/admin/menus', self::MENU)->assertRedirect('/admin/menus');
        $this->post('/admin/menus', self::MENU)->assertSessionHasErrors(['slug', 'name']);
    }

    public static function actions(): array
    {
        return [['view'], ['create'], ['edit'], ['delete']];
    }

    #[DataProvider('actions')]
    public function test_management_actions_are_independent_from_menu_content_access(string $action): void
    {
        $role = Role::factory()->create(['permissions' => ['view-menus', $action.'-menus']]);
        $this->actingAs(User::factory()->for($role)->create());
        $menu = Menu::factory()->create();
        $path = '/admin/menus/'.$menu->id;
        $system = Menu::where('system_key', 'users')->firstOrFail();
        $this->get('/admin/menus/'.$system->id.'/edit')->assertForbidden();
        $this->delete('/admin/menus/'.$system->id)->assertForbidden();
        $this->get($menu->url())->assertForbidden();
        $index = $this->get('/admin/menus')->assertOk();
        if ($action === 'create') {
            $index->assertSee('Tambah menu');
            $this->post('/admin/menus', self::MENU)->assertRedirect('/admin/menus');
            $this->get('/menu/daftar-inventaris')->assertForbidden();
        } else {
            $index->assertDontSee('Tambah menu');
            $this->post('/admin/menus', self::MENU)->assertForbidden();
        }
        if ($action === 'edit') {
            $index->assertSee('Edit '.$menu->name);
            $this->put($path, self::MENU)->assertRedirect('/admin/menus');
        } else {
            $index->assertDontSee('Edit '.$menu->name);
            $this->put($path, self::MENU)->assertForbidden();
        }
        if ($action === 'delete') {
            $index->assertSee('Hapus '.$menu->name);
            $this->delete($path)->assertRedirect('/admin/menus');
        } else {
            $index->assertDontSee('Hapus '.$menu->name);
            $this->delete($path)->assertForbidden();
        }
    }

    #[DataProvider('actions')]
    public function test_content_actions_are_scoped_to_the_selected_menu(string $action): void
    {
        $menu = Menu::factory()->create();
        $item = MenuItem::factory()->for($menu)->create(['title' => 'Laptop']);
        $other = MenuItem::factory()->create(['id' => 88, 'title' => 'Rahasia']);
        $role = Role::factory()->create(['permissions' => ['view-'.$menu->key(), $action.'-'.$menu->key()]]);
        $this->actingAs(User::factory()->for($role)->create());
        $url = $menu->url();
        $index = $this->get($url)->assertOk()->assertSee('Laptop')->assertDontSee('Rahasia');
        $this->get('/admin/menus')->assertForbidden();
        $this->get($other->menu->url())->assertForbidden();
        $this->put($url.'/'.$other->id, ['title' => 'Salah'])->assertNotFound();
        $this->delete($url.'/'.$other->id)->assertNotFound();
        if ($action === 'create') {
            $index->assertSee('Tambah data');
            $this->get($url.'/create')->assertOk();
            $this->post($url, ['title' => 'Meja', 'menu_id' => $other->menu_id])->assertRedirect($url);
            $this->assertDatabaseHas($menu->dataTable(), ['judul' => 'Meja', 'menu_id' => $menu->id]);
            $this->assertDatabaseMissing($other->getTable(), ['judul' => 'Meja']);
        } else {
            $index->assertDontSee('Tambah data');
            $this->get($url.'/create')->assertForbidden();
            $this->post($url, ['title' => 'Meja'])->assertForbidden();
        }
        if ($action === 'edit') {
            $index->assertSee('Edit Laptop');
            $this->get($url.'/'.$item->id.'/edit')->assertOk();
            $this->put($url.'/'.$item->id, ['title' => 'Baru'])->assertRedirect($url);
            $this->assertSame('Baru', $item->fresh()->title);
        } else {
            $index->assertDontSee('Edit Laptop');
            $this->put($url.'/'.$item->id, ['title' => 'Baru'])->assertForbidden();
        }
        if ($action === 'delete') {
            $index->assertSee('Hapus Laptop');
            $this->delete($url.'/'.$item->id)->assertRedirect($url);
            $this->assertModelMissing($item);
        } else {
            $index->assertDontSee('Hapus Laptop');
            $this->delete($url.'/'.$item->id)->assertForbidden();
        }
    }

    public function test_role_validation_rejects_malformed_or_unauthorized_menu_grants(): void
    {
        $menu = Menu::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/admin/roles', ['name' => 'Staf', 'permissions' => ['edit-'.$menu->key()]])
            ->assertSessionHasErrors('permissions');
        $this->post('/admin/roles', ['name' => 'Staf', 'permissions' => ['view-menu-999999']])
            ->assertSessionHasErrors('permissions.0');
        $role = Role::factory()->create(['permissions' => ['view-roles', 'create-roles', 'view-'.$menu->key()]]);
        $this->actingAs(User::factory()->for($role)->create());
        $this->post('/admin/roles', ['name' => 'Staf', 'permissions' => ['view-'.$menu->key(), 'delete-'.$menu->key()]])
            ->assertSessionHasErrors('permissions.1');
        $this->post('/admin/roles', ['name' => 'Staf', 'permissions' => ['view-'.$menu->key()]])
            ->assertRedirect('/admin/roles');
    }
}
