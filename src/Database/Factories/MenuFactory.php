<?php

declare(strict_types=1);

namespace Igniter\Cart\Database\Factories;

use Igniter\Cart\Models\Menu;
use Igniter\Flame\Database\Factories\Factory;
use Override;

class MenuFactory extends Factory
{
    protected $model = Menu::class;

    #[Override]
    public function definition(): array
    {
        return [
            'menu_name' => fake()->sentence(2),
            'menu_price' => fake()->randomFloat(null, 0, 100),
            'minimum_qty' => 1,
            'menu_status' => 1,
        ];
    }
}
