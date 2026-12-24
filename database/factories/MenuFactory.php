<?php

namespace Database\Factories;

use App\Models\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Menu> */
class MenuFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'name' => $name, 'slug' => Str::slug($name), 'section' => 'workspace',
            'icon' => 'folder', 'sort_order' => 20, 'is_active' => true,
        ];
    }
}
