<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.admin_seed' => ['name' => 'Administrator', 'email' => null, 'password' => null]]);
    }

    public function test_database_seeder_creates_a_login_and_preserves_existing_credentials(): void
    {
        config(['auth.admin_seed' => ['email' => 'ADMIN@example.test', 'name' => 'Admin Utama', 'password' => 'contoh-password-1']]);
        $this->seed();
        $user = User::sole();
        $this->assertTrue($user->isAdmin());
        $this->assertSame('Admin Utama', $user->name);
        $this->assertSame('admin@example.test', $user->email);
        $this->assertTrue(Hash::check('contoh-password-1', $user->password));

        config(['auth.admin_seed.password' => 'kata-sandi-lain']);
        $this->seed(AdminSeeder::class);
        $this->assertSame($user->password, User::sole()->password);
        $this->post('/login', ['email' => $user->email, 'password' => 'contoh-password-1'])->assertRedirect('/dashboard');
    }

    public function test_without_configuration_only_the_first_local_admin_is_created(): void
    {
        $this->seed(AdminSeeder::class);
        $user = User::sole();
        $this->assertSame(Role::ADMIN, $user->role_id);
        $this->assertSame('admin@example.test', $user->email);
        $user->update(['email' => 'pemilik@example.test']);
        $this->seed();
        $this->assertSame('pemilik@example.test', User::sole()->email);
    }

    public function test_existing_members_are_not_promoted(): void
    {
        $member = User::factory()->create();
        config(['auth.admin_seed.email' => $member->email]);
        try {
            $this->seed(AdminSeeder::class);
            $this->fail('Email milik anggota harus ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('non-admin', $exception->getMessage());
        }
        $this->assertSame(Role::MEMBER, User::sole()->role_id);
        $this->assertSame($member->password, $member->fresh()->password);
    }

    public function test_production_requires_explicit_credentials(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_EMAIL dan ADMIN_PASSWORD');
        (new AdminSeeder)->run();
    }
}
