<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_switch_each_setting_independently(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/settings')->assertOk()->assertSee('Simpan perubahan');

        foreach ([[0, 1], [1, 0], [0, 0], [1, 1]] as [$registration, $landing]) {
            $this->put('/admin/settings', [
                'registration_enabled' => $registration, 'landing_enabled' => $landing,
            ])->assertSessionHasNoErrors();
            $settings = SiteSetting::current();
            $this->assertSame((bool) $registration, $settings->registration_enabled);
            $this->assertSame((bool) $landing, $settings->landing_enabled);
        }

        $this->put('/admin/settings', ['landing_enabled' => 'invalid'])
            ->assertSessionHasErrors(['registration_enabled', 'landing_enabled']);
    }

    public function test_disabled_registration_blocks_get_and_post_and_hides_links_but_admin_can_add_accounts(): void
    {
        SiteSetting::current()->update(['registration_enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee(route('register'));
        $this->get('/login')->assertOk()->assertDontSee(route('register'));
        $this->get('/register')->assertNotFound();
        $data = [
            'name' => 'Adi', 'email' => 'adi@example.test',
            'password' => 'password', 'password_confirmation' => 'password',
        ];
        $this->post('/register', $data)->assertNotFound();
        $this->assertDatabaseCount('users', 0);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/users', $data + ['role_id' => 2])->assertRedirect('/admin/users');
        $this->assertDatabaseHas('users', ['email' => 'adi@example.test']);
    }

    public function test_disabled_landing_page_redirects_guests_and_signed_in_users(): void
    {
        SiteSetting::current()->update(['landing_enabled' => false]);
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee(route('register'));
        $this->get('/register')->assertOk();
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/dashboard');
    }
}
