<?php

declare(strict_types=1);

namespace Igniter\Cart\Database\Factories;

use Igniter\Cart\Models\Mealtime;
use Igniter\Flame\Database\Factories\Factory;
use Override;

class MealtimeFactory extends Factory
{
    protected $model = Mealtime::class;

    #[Override]
    public function definition(): array
    {
        return [
            'mealtime_name' => fake()->sentence(2),
            'start_time' => fake()->time('H:i'),
            'end_time' => fake()->time('H:i'),
            'validity' => 'daily',
            'mealtime_status' => true,
        ];
    }
}
