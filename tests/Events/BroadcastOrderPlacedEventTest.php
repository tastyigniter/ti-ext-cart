<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Events;

use Igniter\Cart\Events\BroadcastOrderPlacedEvent;
use Igniter\Cart\Models\Order;
use Igniter\Cart\Models\OrderMenu;
use Illuminate\Broadcasting\PrivateChannel;

it('broadcasts on a private channel for the order location', function(): void {
    $order = Order::factory()->create();

    $channels = (new BroadcastOrderPlacedEvent($order))->broadcastOn();

    expect($channels)->toHaveCount(1)
        ->and($channels[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($channels[0]->name)->toBe('private-igniter.order-placed.'.$order->location_id);
});

it('broadcasts under the name the admin listens for', function(): void {
    expect((new BroadcastOrderPlacedEvent(new Order))->broadcastAs())->toBe('cart.order-placed');
});

it('broadcasts item names as a list, without markup', function(): void {
    $order = Order::factory()->create();
    $order->setRelation('menus', $order->newCollection([
        (new OrderMenu)->forceFill(['quantity' => 2, 'name' => 'Burger']),
        (new OrderMenu)->forceFill(['quantity' => 1, 'name' => 'Fries']),
    ]));

    expect((new BroadcastOrderPlacedEvent($order))->broadcastWith()['items'])->toBe(['2 x Burger', '1 x Fries']);
});
