<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Role;
use App\Models\SitePage;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_reproduces_the_gallery_and_is_safe_to_repeat(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('email', 'dara.putri@example.test')->sole();
        $this->seed(DemoSeeder::class);
        $this->assertSame($admin->password, $admin->fresh()->password);
        $this->assertDatabaseCount('users', 18);
        $this->assertDatabaseCount('roles', 4);
        $this->assertSame(1, User::where('role_id', Role::ADMIN)->count());
        $this->assertSame('2026-12-09', User::latest('id')->first()->created_at->toDateString());
        $this->assertDatabaseCount('categories', 5);
        $this->assertDatabaseCount('courses', 8);
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('site_pages', 4);

        $courses = Menu::where('slug', 'kelas')->sole();
        $this->assertSame($courses->id, SitePage::where('slug', 'katalog-kelas')->sole()->blocks[0]['menu_id']);
        $this->assertSame(6, $courses->items()->where('status', 'Terbit')->count());
        $this->get('/')->assertOk()->assertSee('Katalog kelas');
        $this->get('/p/katalog-kelas')->assertOk()->assertSeeInOrder(['Desain Antarmuka', 'Laravel untuk Web', 'Strategi Konten'])
            ->assertSee('Lihat kelas')->assertDontSee('Ilustrasi Digital');
        $this->get('/p/katalog-kelas?page_0=2')->assertOk()->assertSeeInOrder(['Fotografi Produk', 'Riset Pengguna', 'Analisis Data'])
            ->assertDontSee('Identitas Visual')->assertDontSee('Ilustrasi Digital');

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Dara Putri', 'Laras Ayu', 'Fajar Hidayat', 'Rani Maharani', 'Dimas Arya', 'Maya Kirana']);
        $this->get('/menu/kelas')->assertOk()->assertSeeInOrder(['Desain Antarmuka', 'Sinta Laras', 'Laravel untuk Web', 'Arif Wibowo', 'Strategi Konten', 'Aulia Kartika', 'Fotografi Produk', 'Intan Permata']);
        $member = User::where('email', 'intan.permata@example.test')->sole();
        $this->assertTrue($member->can('edit-menu', [$courses, $courses->items()->where('name', 'Fotografi Produk')->firstOrFail()]));
        $this->assertFalse($member->can('edit-menu', [$courses, $courses->items()->where('name', 'Desain Antarmuka')->firstOrFail()]));
        $this->assertSame(['field_owner' => 'view', 'field_state' => 'view', 'field_notes' => 'hidden'], $member->role->column_access[$courses->key()]);
    }

    public function test_existing_installation_is_left_untouched(): void
    {
        $user = User::factory()->admin()->create();

        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Data demo tidak boleh digabungkan dengan data pengguna.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('database terpisah', $error->getMessage());
        }

        $this->assertTrue(User::sole()->is($user));
        $this->assertDatabaseCount('roles', 2);
        $this->assertDatabaseCount('site_pages', 0);
        $this->assertFalse(Menu::whereNull('system_key')->exists());
    }
}
