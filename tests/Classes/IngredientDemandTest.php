<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Classes;

use Igniter\Cart\CartItem;
use Igniter\Cart\Classes\IngredientDemand;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Order;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\Stock;
use Igniter\Local\Models\Location;

beforeEach(function(): void {
    $this->location = Location::factory()->create();
    $this->bread = Ingredient::factory()->create(['name' => 'Bread', 'unit' => 'slice']);
    $this->cheese = Ingredient::factory()->create(['name' => 'Cheese', 'unit' => null]);

    $this->menu = Menu::factory()->create();
    $this->menu->syncIngredientUsage([
        ['ingredient_id' => $this->bread->getKey(), 'quantity' => 2],
        ['ingredient_id' => $this->cheese->getKey(), 'quantity' => 1],
    ]);

    $this->optionValue = MenuOptionValue::factory()->create();
    $this->optionValue->syncIngredientUsage([['ingredient_id' => $this->cheese->getKey(), 'quantity' => 1]]);
    $this->menuItemOptionValue = MenuItemOptionValue::factory()->create([
        'option_value_id' => $this->optionValue->getKey(),
    ]);
});

it('totals ingredients for a cart line with options', function(): void {
    $demand = (new IngredientDemand)->addCartLine($this->menu->fresh(), 2, [
        ['id' => 1, 'values' => [
            ['id' => $this->menuItemOptionValue->getKey(), 'qty' => 3, 'free_qty' => 3],
            ['id' => 999999, 'qty' => 1],
        ]],
    ]);

    // bread: 2 x 2, cheese: 1 x 2 + option 1 x 3 x 2 (free quantities still use ingredients)
    expect($demand->quantities())->toEqual([
        $this->bread->getKey() => 4,
        $this->cheese->getKey() => 8,
    ])->and($demand->isEmpty())->toBeFalse();
});

it('totals ingredients across cart items', function(): void {
    $cartItem = CartItem::fromBuyable($this->menu, [
        ['id' => 1, 'name' => 'Extras', 'values' => [
            ['id' => $this->menuItemOptionValue->getKey(), 'name' => 'Extra cheese', 'price' => 1, 'qty' => 1],
        ]],
    ]);
    $cartItem->setQuantity(2);
    $cartItem->associate(Menu::class);

    $deletedItem = CartItem::fromBuyable($this->menu);
    $deletedItem->id = 999999;
    $deletedItem->associate(Menu::class);

    $demand = IngredientDemand::fromCartItems([$cartItem, $deletedItem]);

    expect($demand->quantities())->toEqual([
        $this->bread->getKey() => 4,
        $this->cheese->getKey() => 4,
    ]);
});

it('ignores consumers with no quantity', function(): void {
    $demand = (new IngredientDemand)->addConsumer($this->menu, 0);

    expect($demand->isEmpty())->toBeTrue()
        ->and($demand->shortages($this->location))->toBe([]);
});

it('totals ingredients for an order', function(): void {
    $order = Order::factory()->create(['location_id' => $this->location->getKey()]);
    OrderMenu::create(['order_id' => $order->getKey(), 'menu_id' => 999999, 'quantity' => 4]);
    $orderMenu = OrderMenu::create(['order_id' => $order->getKey(), 'menu_id' => $this->menu->getKey(), 'quantity' => 3]);
    $orderMenu->menu_options()->create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_value_id' => $this->menuItemOptionValue->getKey(),
        'quantity' => 2,
    ]);

    $demand = IngredientDemand::fromOrder($order->fresh());

    expect($demand->quantities())->toEqual([
        $this->bread->getKey() => 6,
        $this->cheese->getKey() => 9,
    ]);
});

it('only includes ingredients stocked at the location', function(): void {
    $this->bread->locations()->attach(Location::factory()->create());

    $items = (new IngredientDemand)->addConsumer($this->menu->fresh(), 1)->forLocation($this->location);

    expect($items)->toHaveCount(1)
        ->and($items->first()['ingredient']->getKey())->toBe($this->cheese->getKey())
        ->and($items->first()['quantity'])->toBe(1);
});

it('reports shortages for tracked ingredients only', function(): void {
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 3]);
    Stock::factory()->for($this->location)->for($this->cheese, 'stockable')->create([
        'quantity' => 0,
        'is_tracked' => false,
    ]);

    $demand = (new IngredientDemand)->addConsumer($this->menu->fresh(), 2);

    expect($demand->shortages($this->location->getKey()))->toMatchArray([
        [
            'ingredient' => $demand->forLocation($this->location)->first()['ingredient'],
            'name' => 'Bread',
            'needed' => 4,
            'available' => 3,
            'unit' => 'slice',
        ],
    ]);
});

it('reports no shortages when there is enough stock', function(): void {
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 4]);

    expect((new IngredientDemand)->addConsumer($this->menu->fresh(), 2)->shortages($this->location))->toBe([]);
});

it('reports no stock available when an ingredient has an out of stock override', function(): void {
    Stock::factory()->for($this->location)->for($this->cheese, 'stockable')
        ->outOfStockIndefinitely()->create(['quantity' => 10]);

    $shortages = (new IngredientDemand)->addConsumer($this->menu->fresh(), 1)->shortages($this->location);

    expect($shortages)->toHaveCount(1)
        ->and($shortages[0]['name'])->toBe('Cheese')
        ->and($shortages[0]['available'])->toBe(0)
        ->and($shortages[0]['unit'])->toBe('');
});
