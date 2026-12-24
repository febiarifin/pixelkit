<?php

namespace Database\Factories;

use App\Models\SitePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SitePage> */
class SitePageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3), 'slug' => fake()->unique()->slug(), 'summary' => fake()->sentence(),
            'appearance' => ['theme' => 'soft', 'align' => 'left', 'width' => 'wide'],
            'blocks' => [['type' => 'text', 'heading' => 'Pengantar', 'body' => '<p>Selamat datang.</p>']],
            'audience' => 'members', 'published' => false, 'show_nav' => false,
        ];
    }
}
