<?php

declare(strict_types=1);

namespace Igniter\Cart\Database\Factories;

use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Flame\Database\Factories\Factory;
use Override;

class MenuOptionValueFactory extends Factory
{
    protected $model = MenuOptionValue::class;

    #[Override]
    public function definition(): array
    {
        return [
            'option_id' => fake()->randomNumber(8),
            // The model needs at least 2 characters, and a single word can be just "a".
            'name' => fake()->words(2, true),
            'price' => fake()->randomFloat(2, 10, 100),
        ];
    }
}
