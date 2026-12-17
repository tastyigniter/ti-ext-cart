<?php

declare(strict_types=1);

namespace Igniter\Cart\Database\Factories;

use Igniter\Cart\Models\Ingredient;
use Igniter\Flame\Database\Factories\Factory;
use Override;

class IngredientFactory extends Factory
{
    protected $model = Ingredient::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(2),
            'description' => fake()->paragraph(),
            'is_allergen' => fake()->boolean(),
            'status' => fake()->boolean(),
        ];
    }
}
