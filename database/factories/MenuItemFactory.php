<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MenuItem> */
class MenuItemFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (MenuItem $item): void {
            $menu = Menu::findOrFail($item->menu_id);
            $values = $item->getAttributes();
            $item->setTable($menu->dataTable())->setRawAttributes([
                'menu_id' => $menu->id,
                ...array_intersect_key($values, ['id' => true]),
                ...$menu->toDatabaseValues($values),
            ]);
        });
    }

    public function definition(): array
    {
        return [
            'menu_id' => Menu::factory(),
            'title' => fake()->sentence(),
            'description' => fake()->paragraph(),
        ];
    }
}
