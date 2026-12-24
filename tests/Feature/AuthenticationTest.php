<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_always_creates_a_member(): void
    {
        $this->get('/register')->assertOk();
        $this->post('/register', [
            'name' => 'Anisa',
            'email' => 'ANISA@example.test',
            'password' => 'pass-example',
            'password_confirmation' => 'pass-example',
            'role_id' => Role::ADMIN,
        ])->assertRedirect('/dashboard');

        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::MEMBER, $user->role_id);
        $this->assertSame('anisa@example.test', $user->email);
        $this->assertTrue(Hash::check('pass-example', $user->password));
        $this->get('/dashboard')->assertOk()->assertSee('Member')->assertDontSee('Pengguna terbaru');
    }

    public function test_password_confirmation_is_required_and_emails_must_be_unique(): void
    {
        User::factory()->create(['email' => 'ani@example.test']);
        $this->post('/register', [
            'name' => 'Ani', 'email' => 'ANI@example.test', 'password' => '12345678',
        ])->assertSessionHasErrors(['password', 'email']);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_password_change_and_logout(): void
    {
        $user = User::factory()->create();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/profile')->assertOk();

        $new = ['password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru'];
        $this->put('/profile/password', ['current_password' => 'salah'] + $new)->assertSessionHasErrors('current_password');
        $this->put('/profile/password', ['current_password' => 'password'] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('passwordbaru', $user->fresh()->password));
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_login_attempts_are_limited(): void
    {
        $data = ['email' => 'unknown@example.test', 'password' => 'salah'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $data)->assertSessionHasErrors('email');
        }
        $this->post('/login', $data)->assertTooManyRequests();
    }

    public function test_admin_command_cannot_take_over_an_existing_account(): void
    {
        $this->artisan('admin:create admin@example.test --generate')->assertSuccessful();
        $this->assertTrue(User::firstOrFail()->isAdmin());
        $this->artisan('admin:create admin@example.test --generate')->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admins_must_use_profile_to_change_their_own_password(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put('/admin/users/'.$admin->id, [
            'name' => $admin->name, 'email' => $admin->email, 'role_id' => Role::ADMIN,
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('password');
        $this->assertSame($admin->password, $admin->fresh()->password);
    }
}
