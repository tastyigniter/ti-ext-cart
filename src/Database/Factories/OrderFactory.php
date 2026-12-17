<?php

declare(strict_types=1);

namespace Igniter\Cart\Database\Factories;

use Igniter\Cart\Models\Order;
use Igniter\Flame\Database\Factories\Factory;
use Igniter\Local\Models\Location;
use Override;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    #[Override]
    public function definition(): array
    {
        return [
            'customer_id' => fake()->randomNumber(8),
            'first_name' => fake()->firstName,
            'last_name' => fake()->lastName,
            'email' => fake()->email,
            'telephone' => fake()->phoneNumber,
            'location_id' => Location::factory(),
            'address_id' => fake()->randomNumber(8),
            'total_items' => fake()->randomNumber(2),
            'cart' => '',
            'comment' => fake()->sentence,
            'payment' => 'Cash',
            'order_type' => 'delivery',
            'order_date' => fake()->dateTimeBetween('-1 year', 'now'),
            'order_time' => fake()->time(),
            'order_total' => fake()->randomFloat(2, 10, 100),
            'status_id' => fake()->randomNumber(8),
        ];
    }
}
