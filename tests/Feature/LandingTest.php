<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_public_landing_page_with_registration_and_login(): void
    {
        $this->get('/')->assertOk()->assertSee('Bangun aplikasi')
            ->assertSee(route('register'))->assertSee(route('login'));
    }
}
