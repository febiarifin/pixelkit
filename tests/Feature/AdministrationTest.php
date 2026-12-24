<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_start_without_administration_permissions(): void
    {
        $this->get('/admin/users')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['users', 'roles', 'settings'] as $page) {
            $this->get('/admin/'.$page)->assertForbidden();
        }
        $this->post('/admin/roles', ['name' => 'Pemilik'])->assertForbidden();
        $this->put('/admin/settings', ['registration_enabled' => false, 'landing_enabled' => false])->assertForbidden();
        $this->put('/admin/users/'.$user->id, ['role_id' => Role::ADMIN])->assertForbidden();
        $this->delete('/admin/users/'.$user->id)->assertForbidden();
        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_custom_roles_only_receive_selected_read_permissions(): void
    {
        $role = Role::factory()->create(['permissions' => ['view-dashboard', 'view-users']]);
        $this->actingAs(User::factory()->for($role)->create());
        $this->get('/dashboard')->assertOk()->assertSee(route('admin.users.index'));
        $this->get('/admin/users')->assertOk()->assertDontSee('Tambah pengguna');
        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->post('/admin/users')->assertForbidden();
    }

    public function test_read_only_users_cannot_modify_roles_or_site_settings(): void
    {
        $role = Role::factory()->create(['permissions' => ['view-roles', 'view-settings']]);
        $this->actingAs(User::factory()->for($role)->create());
        $this->get('/admin/roles')->assertOk()->assertDontSee('Tambah role');
        $this->get('/admin/settings')->assertOk()->assertDontSee('Simpan perubahan');
        $this->put('/admin/settings', ['registration_enabled' => 0, 'landing_enabled' => 0])->assertForbidden();
        $this->delete('/admin/roles/'.$role->id)->assertForbidden();
        $this->assertDatabaseHas('site_settings', ['registration_enabled' => true, 'landing_enabled' => true]);
    }

    public function test_pagination_preserves_search_and_role_filters(): void
    {
        User::factory(11)->create(['name' => 'Anggota']);
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/users?q=Anggota&role=2')
            ->assertOk()->assertSee('q=Anggota&role=2&page=2');
    }

    public function test_admin_can_manage_roles_and_cannot_remove_a_role_in_use(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/roles')->assertOk();
        $this->get('/admin/roles/create')->assertOk();
        $this->post('/admin/roles', ['name' => 'admin'])->assertSessionHasErrors('name');
        $this->post('/admin/roles', ['name' => 'Editor', 'permissions' => ['admin']])
            ->assertSessionHasErrors('permissions.0');
        $this->post('/admin/roles', ['name' => 'Editor', 'permissions' => ['view-roles']])
            ->assertRedirect('/admin/roles');

        $role = Role::where('name', 'Editor')->firstOrFail();
        $url = '/admin/roles/'.$role->id;
        $this->get($url.'/edit')->assertOk();
        $this->put($url, ['name' => 'Penulis'])->assertRedirect('/admin/roles');
        $this->assertSame([], $role->fresh()->permissions);
        $this->assertSame('Penulis', $role->fresh()->name);
        $member = User::factory()->for($role)->create();
        $this->delete($url)->assertSessionHasErrors('role');
        $this->assertModelExists($role);
        $member->delete();
        $this->delete($url)->assertRedirect('/admin/roles');
        $this->assertModelMissing($role);
    }

    public function test_admin_can_search_filter_create_edit_and_delete_accounts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/dashboard')->assertOk()->assertSee('Pengguna terbaru');
        $this->get('/admin/users/create')->assertOk();
        $data = ['name' => 'Citra', 'email' => 'citra@example.test', 'role_id' => Role::MEMBER];
        $this->post('/admin/users', $data + ['password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect('/admin/users');
        $user = User::where('email', $data['email'])->firstOrFail();
        $url = '/admin/users/'.$user->id;
        $this->get('/admin/users?role=2&q=citra')->assertOk()->assertSee($data['email']);
        $this->get('/admin/users?role=1&q=citra')->assertOk()->assertDontSee($data['email']);
        $this->get($url.'/edit')->assertOk();
        $this->put($url, ['name' => 'Citra Ayu', 'role_id' => Role::ADMIN, 'password' => ''] + $data)
            ->assertRedirect('/admin/users');
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertTrue($user->fresh()->isAdmin());
        $this->delete($url)->assertRedirect('/admin/users');
        $this->assertModelMissing($user);
    }

    public function test_admin_cannot_delete_or_demote_self_or_rename_system_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->delete('/admin/users/'.$admin->id)->assertForbidden();
        $this->put('/admin/users/'.$admin->id, [
            'name' => $admin->name, 'email' => $admin->email, 'role_id' => Role::MEMBER,
        ])->assertSessionHasErrors('role_id');
        $this->assertTrue($admin->fresh()->isAdmin());
        foreach ([Role::ADMIN, Role::MEMBER] as $id) {
            $this->put('/admin/roles/'.$id, ['name' => 'Lain'])->assertForbidden();
            $this->delete('/admin/roles/'.$id)->assertForbidden();
        }
    }
}
