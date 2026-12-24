<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrading_an_existing_role_keeps_previously_available_menus(): void
    {
        $role = Role::factory()->create(['permissions' => ['view-users', 'view-settings']]);
        $migration = require database_path('migrations/2026_12_19_214902_expand_role_menu_permissions.php');
        $migration->up();
        $this->assertEqualsCanonicalizing(
            [...Role::DEFAULT_PERMISSIONS, 'view-users', 'view-settings'],
            $role->fresh()->grants()
        );
        $migration->down();
        $this->assertSame(['view-users', 'view-settings'], $role->fresh()->permissions);
    }

    public function test_new_members_use_the_permissions_set_by_an_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->put('/admin/roles/2', ['permissions' => ['view-profile']])->assertRedirect('/admin/roles');
        $this->post('/logout');
        $this->post('/register', [
            'name' => 'Indah',
            'email' => 'indah@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect('/profile');
        $this->get('/profile')->assertOk()->assertDontSee('Ubah kata sandi');
        $this->get('/dashboard')->assertForbidden();
        $this->get('/no-access')->assertRedirect('/profile');
    }

    public function test_admin_can_change_member_permissions_without_changing_the_system_role(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/roles')->assertOk()->assertSee('Atur akses Member')->assertDontSee('Atur akses Admin');
        $this->get('/admin/roles/1/edit')->assertForbidden();
        $this->put('/admin/roles/1', ['permissions' => []])->assertForbidden();

        $form = $this->get('/admin/roles/2/edit')->assertOk()->assertSee('Hak akses per menu');
        foreach (Role::permissionKeys() as $permission) {
            $form->assertSee('value="'.$permission.'"', false);
        }
        $form->assertDontSee('create-settings')->assertDontSee('delete-profile')->assertDontSee('edit-dashboard');
        $grants = ['view-profile', 'view-users', 'create-users'];
        $this->put('/admin/roles/2', ['permissions' => $grants])->assertRedirect('/admin/roles');
        $member = Role::findOrFail(Role::MEMBER);
        $this->assertSame('Member', $member->name);
        $this->assertSame($grants, $member->permissions);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/users')->assertOk()->assertSee('Tambah pengguna')->assertDontSee(route('dashboard'));
        $this->get('/dashboard')->assertForbidden();
        $this->get('/profile')->assertOk()->assertDontSee('Ubah kata sandi');
        $this->put('/profile/password')->assertForbidden();
    }

    public function test_invalid_actions_and_missing_view_permission_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/admin/roles', ['name' => 'Editor', 'permissions' => ['edit-users']])
            ->assertSessionHasErrors('permissions');
        $this->post('/admin/roles', ['name' => 'Editor', 'permissions' => ['view-settings', 'delete-settings']])
            ->assertSessionHasErrors('permissions.1');
        $this->post('/admin/roles', ['name' => 'Editor', 'permissions' => ['view-roles', 'view-roles']])
            ->assertSessionHasErrors('permissions.1');
        $this->from('/admin/roles/create')->post('/admin/roles', [
            'name' => 'Editor', 'permissions' => [['view-users']],
        ])->assertSessionHasErrors('permissions.0');
        $this->get('/admin/roles/create')->assertOk();
        $this->assertDatabaseMissing('roles', ['name' => 'Editor']);

        $this->actingAs($this->account(['edit-settings', 'delete-users']));
        $this->put('/admin/settings')->assertForbidden();
        $this->delete('/admin/users/'.User::factory()->create()->id)->assertForbidden();
    }

    public static function actions(): array
    {
        return [
            'lihat saja' => ['view'],
            'tambah' => ['create'],
            'edit' => ['edit'],
            'hapus' => ['delete'],
        ];
    }

    #[DataProvider('actions')]
    public function test_user_actions_are_granted_individually(string $action): void
    {
        $target = User::factory()->create(['name' => 'Ayu']);
        $this->actingAs($this->account(array_unique(['view-users', $action.'-users'])));
        $url = '/admin/users/'.$target->id;
        $index = $this->get('/admin/users')->assertOk();
        $data = ['name' => 'Dina', 'email' => 'dina@example.test', 'role_id' => Role::MEMBER];

        if ($action === 'create') {
            $index->assertSee('Tambah pengguna');
            $this->get('/admin/users/create')->assertOk();
            $this->post('/admin/users', $data + ['password' => 'password', 'password_confirmation' => 'password'])
                ->assertRedirect('/admin/users');
            $this->assertDatabaseHas('users', $data);
        } else {
            $index->assertDontSee('Tambah pengguna');
            $this->get('/admin/users/create')->assertForbidden();
            $this->post('/admin/users', $data)->assertForbidden();
        }

        if ($action === 'edit') {
            $index->assertSee('Edit Ayu');
            $this->get($url.'/edit')->assertOk();
            $this->patch($url, $data)->assertRedirect('/admin/users');
            $this->assertSame('Dina', $target->fresh()->name);
        } else {
            $index->assertDontSee('Edit Ayu');
            $this->get($url.'/edit')->assertForbidden();
            $this->put($url, $data)->assertForbidden();
        }

        if ($action === 'delete') {
            $index->assertSee('Hapus Ayu');
            $this->delete($url)->assertRedirect('/admin/users');
            $this->assertModelMissing($target);
        } else {
            $index->assertDontSee('Hapus Ayu');
            $this->delete($url)->assertForbidden();
            $this->assertModelExists($target);
        }
    }

    #[DataProvider('actions')]
    public function test_role_actions_are_granted_individually(string $action): void
    {
        $target = Role::factory()->create(['name' => 'Staf']);
        $this->actingAs($this->account(array_unique(['view-roles', $action.'-roles'])));
        $url = '/admin/roles/'.$target->id;
        $index = $this->get('/admin/roles')->assertOk();
        $data = ['name' => 'Operator', 'permissions' => ['view-dashboard']];

        if ($action === 'create') {
            $index->assertSee('Tambah role');
            $this->get('/admin/roles/create')->assertOk()->assertDontSee('value="edit-roles"', false);
            $this->post('/admin/roles', $data)->assertRedirect('/admin/roles');
            $this->assertDatabaseHas('roles', ['name' => 'Operator']);
        } else {
            $index->assertDontSee('Tambah role');
            $this->get('/admin/roles/create')->assertForbidden();
            $this->post('/admin/roles', $data)->assertForbidden();
        }

        if ($action === 'edit') {
            $index->assertSee('Atur akses Staf');
            $this->get($url.'/edit')->assertOk();
            $this->put($url, $data)->assertRedirect('/admin/roles');
            $this->assertSame(['view-dashboard'], $target->fresh()->permissions);
        } else {
            $index->assertDontSee('Atur akses Staf');
            $this->get($url.'/edit')->assertForbidden();
            $this->patch($url, $data)->assertForbidden();
        }

        if ($action === 'delete') {
            $index->assertSee('Hapus Staf');
            $this->delete($url)->assertRedirect('/admin/roles');
            $this->assertModelMissing($target);
        } else {
            $index->assertDontSee('Hapus Staf');
            $this->delete($url)->assertForbidden();
            $this->assertModelExists($target);
        }
    }

    public function test_delegates_cannot_elevate_themselves_or_control_more_privileged_accounts(): void
    {
        $actor = $this->account([
            'view-users', 'create-users', 'edit-users', 'delete-users',
            'view-roles', 'create-roles', 'edit-roles', 'delete-roles',
        ]);
        $this->actingAs($actor);
        $manager = $this->account(['view-settings', 'edit-settings']);
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();
        $data = ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'password', 'password_confirmation' => 'password'];

        foreach ([$admin, $manager] as $protected) {
            $this->get('/admin/users/'.$protected->id.'/edit')->assertForbidden();
            $this->put('/admin/users/'.$protected->id, $data + ['role_id' => Role::MEMBER])->assertForbidden();
            $this->delete('/admin/users/'.$protected->id)->assertForbidden();
            $this->post('/admin/users', $data + ['role_id' => $protected->role_id])->assertForbidden();
            $this->put('/admin/users/'.$member->id, $data + ['role_id' => $protected->role_id])->assertForbidden();
            $this->assertModelExists($protected);
        }

        foreach ([$actor->role_id, $manager->role_id, Role::MEMBER, Role::ADMIN] as $roleId) {
            $this->get('/admin/roles/'.$roleId.'/edit')->assertForbidden();
            $this->put('/admin/roles/'.$roleId, ['permissions' => ['view-settings']])->assertForbidden();
            $this->delete('/admin/roles/'.$roleId)->assertForbidden();
        }
        $this->delete('/admin/users/'.$actor->id)->assertForbidden();
        $this->post('/admin/roles', ['name' => 'Manager', 'permissions' => ['view-settings']])
            ->assertSessionHasErrors('permissions.0');
        $role = Role::factory()->create();
        $this->put('/admin/roles/'.$role->id, ['name' => $role->name, 'permissions' => ['view-settings']])
            ->assertSessionHasErrors('permissions.0');
        $this->assertSame(Role::DEFAULT_PERMISSIONS, $role->fresh()->permissions);
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseMissing('roles', ['name' => 'Manager']);
    }

    public function test_a_settings_editor_can_save_changes_without_dashboard_or_profile_access(): void
    {
        $role = Role::factory()->create(['permissions' => ['view-settings', 'edit-settings']]);
        $user = User::factory()->for($role)->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin/settings');
        $this->get('/admin/settings')->assertOk()->assertSee('Simpan perubahan')
            ->assertDontSee(route('profile'))->assertDontSee(route('dashboard'));
        $this->put('/admin/settings', ['registration_enabled' => 0, 'landing_enabled' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(SiteSetting::current()->registration_enabled);
        $this->get('/')->assertRedirect('/admin/settings');
        $this->get('/login')->assertRedirect('/admin/settings');
        $this->get('/dashboard')->assertForbidden();
        $this->get('/profile')->assertForbidden();
        $this->put('/profile/password')->assertForbidden();
    }

    public function test_an_account_with_all_permissions_removed_can_still_sign_out(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $role = Role::factory()->create();
        $user = User::factory()->for($role)->create();
        $this->put('/admin/roles/'.$role->id, ['name' => $role->name])->assertRedirect('/admin/roles');
        $this->assertSame([], $role->fresh()->permissions);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/no-access');
        $this->get('/no-access')->assertOk()->assertSee('Belum ada akses');
        $this->get('/profile')->assertForbidden();
        $this->get('/dashboard')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    private function account(array $permissions): User
    {
        $role = Role::factory()->create(['permissions' => [...Role::DEFAULT_PERMISSIONS, ...$permissions]]);

        return User::factory()->for($role)->create();
    }
}
