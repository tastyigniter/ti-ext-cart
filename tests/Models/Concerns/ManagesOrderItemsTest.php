<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Models\Concerns;

use Igniter\Cart\CartItemOption;
use Igniter\Cart\CartItemOptions;
use Igniter\Cart\CartItemOptionValue;
use Igniter\Cart\CartItemOptionValues;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Order;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\OrderMenuOptionValue;
use Igniter\Cart\Models\Stock;
use Igniter\Local\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('subtracts stock correctly', function(): void {
    $order = Order::factory()->create();

    $menu = Menu::factory()
        ->hasAttached($order->location)
        ->create();

    $menuStock = Stock::factory()
        ->for($order->location)
        ->for($menu, 'stockable')
        ->create(['quantity' => 10]);

    $menuOptionValue = MenuOptionValue::factory()->create();
    $menuItemOptionValue = MenuItemOptionValue::factory()->create([
        'option_value_id' => $menuOptionValue->getKey(),
    ]);
    $menuItemOptionValue2 = MenuItemOptionValue::factory()->create([
        'option_value_id' => 123,
    ]);
    $menuOptionStock = Stock::factory()
        ->for($order->location)
        ->for($menuOptionValue, 'stockable')
        ->create(['quantity' => 10]);

    OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => 123,
        'quantity' => 5,
    ]);
    $orderMenu = OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $menu->getKey(),
        'quantity' => 5,
    ]);

    $orderMenu->menu_options()->create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_value_id' => 123,
        'quantity' => 5,
    ]);
    $orderMenu->menu_options()->create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_value_id' => $menuItemOptionValue->getKey(),
        'quantity' => 5,
    ]);
    $orderMenu->menu_options()->create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_value_id' => $menuItemOptionValue2->getKey(),
        'quantity' => 5,
    ]);

    $order->subtractStock();

    $menuStock->refresh();
    $menuOptionStock->refresh();

    expect($menuStock->quantity)->toBe(5)
        ->and($menuOptionStock->quantity)->toBe(5);
});

it('gets order menus correctly', function(): void {
    $order = Order::factory()->create();
    $menu = Menu::factory()->create();

    $orderMenu = OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $menu->getKey(),
    ]);

    $orderMenus = $order->getOrderMenus();

    expect($orderMenus->first()->menu_id)->toBe($orderMenu->menu_id);
});

it('gets order menu options correctly', function(): void {
    $order = Order::factory()->create();
    $menu = Menu::factory()->create();
    $menuItemOption = MenuItemOption::factory()->create();
    $menuItemOptionValue = MenuItemOptionValue::factory()->create();

    $orderMenu = OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $menu->getKey(),
        'comment' => 'Test comment',
    ]);

    $orderMenuOptionValue = OrderMenuOptionValue::create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_id' => $menuItemOption->getKey(),
        'menu_option_value_id' => $menuItemOptionValue->getKey(),
    ]);

    $orderMenuOption = $order->getOrderMenuOptions()->first()->first();

    expect($orderMenuOption->order_menu_id)->toBe($orderMenuOptionValue->order_menu_id)
        ->and($order->getOrderMenusWithOptions()->toArray())->toBeArray()
        ->and(!empty($order->getOrderMenusWithOptions()->first()->comment))->toBeTrue();
});

it('gets order totals correctly', function(): void {
    $order = Order::factory()->create();

    $order->totals()->create([
        'code' => 'subtotal',
        'title' => 'Subtotal',
        'value' => 10.00,
    ]);

    $orderTotals = $order->getOrderTotals();

    expect($orderTotals->first())->code->toBe('subtotal');
});

it('adds order totals correctly', function(): void {
    $order = Order::factory()->create();
    OrderMenu::create([
        'order_id' => $order->getKey(),
        'quantity' => 5,
        'price' => 10,
        'subtotal' => 10,
    ]);

    $order->addOrderTotals([
        ['code' => 'tax', 'title' => 'Tax', 'value' => 1.00, 'is_summable' => true],
        ['code' => 'service-charge', 'title' => 'Service charge', 'value' => 21.00, 'is_summable' => false],
        ['code' => 'total', 'title' => 'Total', 'value' => 11.00],
    ]);

    $order = $order->fresh();
    expect($order->totals()->count())->toBe(3)
        ->and($order->order_total)->toBe(11.00);
});

it('syncs order totals removing rows absent from the given set', function(): void {
    $order = Order::factory()->create();
    OrderMenu::create([
        'order_id' => $order->getKey(),
        'quantity' => 1,
        'price' => 10,
        'subtotal' => 10,
    ]);

    $order->addOrUpdateOrderTotal([
        'code' => 'tip',
        'title' => 'Tip',
        'value' => 2.50,
        'is_summable' => true,
    ]);

    $order->addOrderTotals([
        ['code' => 'delivery', 'title' => 'Delivery', 'value' => 2.50, 'is_summable' => true],
        ['code' => 'subtotal', 'title' => 'Subtotal', 'value' => 10.00],
        ['code' => 'total', 'title' => 'Total', 'value' => 12.50],
    ]);

    $order = $order->fresh();
    expect($order->totals()->where('code', 'tip')->exists())->toBeFalse()
        ->and($order->totals()->count())->toBe(3)
        ->and($order->order_total)->toBe(12.50);
});

it('stores order menu option values as json encoded once', function(): void {
    $order = Order::factory()->create();
    $menu = Menu::factory()->create();

    $order->addOrderMenus([
        (object)[
            'id' => $menu->getKey(),
            'name' => $menu->menu_name,
            'qty' => 1,
            'price' => $menu->menu_price,
            'subtotal' => $menu->menu_price,
            'comment' => '',
            'options' => CartItemOptions::make([
                CartItemOption::fromArray([
                    'id' => 1,
                    'name' => 'Toppings',
                    'values' => CartItemOptionValues::make([
                        CartItemOptionValue::fromArray([
                            'id' => 2,
                            'name' => 'Cheese',
                            'price' => 10,
                            'qty' => 1,
                        ]),
                    ]),
                ]),
            ]),
        ],
    ]);

    $orderMenu = $order->fresh()->menus->first();
    $storedValue = DB::table('order_menus')->where('order_menu_id', $orderMenu->getKey())->value('option_values');

    expect(json_decode((string)$storedValue, true))->toBe($orderMenu->option_values)
        ->and($orderMenu->option_values)->toBe([
            [
                'id' => 1,
                'name' => 'Toppings',
                'values' => [
                    ['id' => 2, 'name' => 'Cheese', 'qty' => 1, 'price' => 10, 'free_qty' => 0, 'subtotal' => 10],
                ],
                'subtotal' => 10,
            ],
        ]);
});

it('does not unserialize php serialized order menu option values', function(): void {
    $orderMenu = new OrderMenu;
    $orderMenu->setRawAttributes(['option_values' => serialize(serialize([]))]);

    expect($orderMenu->option_values)->toBeNull();
});

it('stores zero price for fully free order menu options', function(): void {
    $order = Order::factory()->create();
    $menu = Menu::factory()->create();

    $order->addOrderMenus([
        (object)[
            'id' => $menu->getKey(),
            'name' => $menu->menu_name,
            'qty' => 1,
            'price' => $menu->menu_price,
            'subtotal' => $menu->menu_price,
            'comment' => '',
            'options' => CartItemOptions::make([
                CartItemOption::fromArray([
                    'id' => 1,
                    'name' => 'Toppings',
                    'values' => CartItemOptionValues::make([
                        CartItemOptionValue::fromArray([
                            'id' => 1,
                            'name' => 'Cheese',
                            'price' => 10,
                            'qty' => 1,
                            'free_qty' => 1,
                        ]),
                    ]),
                ]),
            ]),
        ],
    ]);

    $storedOption = $order->fresh()->menu_options->first();

    expect($storedOption->order_option_price)->toBe(0.0)
        ->and($storedOption->free_qty)->toBe(1);
});

it('stores unit price for partially free order menu options', function(): void {
    $order = Order::factory()->create();
    $menu = Menu::factory()->create();

    $order->addOrderMenus([
        (object)[
            'id' => $menu->getKey(),
            'name' => $menu->menu_name,
            'qty' => 1,
            'price' => $menu->menu_price,
            'subtotal' => $menu->menu_price,
            'comment' => '',
            'options' => CartItemOptions::make([
                CartItemOption::fromArray([
                    'id' => 1,
                    'name' => 'Toppings',
                    'values' => CartItemOptionValues::make([
                        CartItemOptionValue::fromArray([
                            'id' => 1,
                            'name' => 'Cheese',
                            'price' => 10,
                            'qty' => 2,
                            'free_qty' => 1,
                        ]),
                    ]),
                ]),
            ]),
        ],
    ]);

    $storedOption = $order->fresh()->menu_options->first();

    expect($storedOption->order_option_price)->toBe(10.0)
        ->and($storedOption->free_qty)->toBe(1);
});

it('subtracts ingredient stock used by order items and options', function(): void {
    $order = Order::factory()->create();
    $otherLocation = Location::factory()->create();

    $bread = Ingredient::factory()->create(['name' => 'Bread']);
    $cheese = Ingredient::factory()->create(['name' => 'Cheese']);
    $tomato = Ingredient::factory()->create(['name' => 'Tomato']);
    $tomato->locations()->attach($otherLocation);

    $breadStock = Stock::factory()->for($order->location)->for($bread, 'stockable')
        ->create(['quantity' => 10, 'low_stock_alert' => false]);
    $cheeseStock = Stock::factory()->for($order->location)->for($cheese, 'stockable')
        ->create(['quantity' => 10, 'low_stock_alert' => false]);

    $menu = Menu::factory()->create();
    $menu->syncIngredientUsage([
        ['ingredient_id' => $bread->getKey(), 'quantity' => 2],
        ['ingredient_id' => $tomato->getKey(), 'quantity' => 1],
    ]);

    $menuOptionValue = MenuOptionValue::factory()->create();
    $menuOptionValue->syncIngredientUsage([['ingredient_id' => $cheese->getKey(), 'quantity' => 1]]);
    $menuItemOptionValue = MenuItemOptionValue::factory()->create([
        'option_value_id' => $menuOptionValue->getKey(),
    ]);

    $orderMenu = OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $menu->getKey(),
        'quantity' => 2,
    ]);
    $orderMenu->menu_options()->create([
        'order_id' => $order->getKey(),
        'order_menu_id' => $orderMenu->getKey(),
        'menu_option_value_id' => $menuItemOptionValue->getKey(),
        'quantity' => 3,
    ]);

    $order->subtractStock();

    expect($breadStock->refresh()->quantity)->toBe(6)
        ->and($cheeseStock->refresh()->quantity)->toBe(4)
        ->and($breadStock->history()->first())->order_id->toBe($order->getKey())
        ->and($tomato->stocks()->count())->toBe(0);
});

it('records every oversold unit when staged orders for low stock are all paid', function(): void {
    Mail::fake();
    $location = Location::factory()->create();
    $menu = Menu::factory()->hasAttached($location)->create();
    $stock = Stock::factory()
        ->for($location)
        ->for($menu, 'stockable')
        ->create(['quantity' => 1, 'is_tracked' => true]);

    // Three checkouts validated against stock=1 before any of them was paid.
    $orders = collect(range(1, 3))->map(function() use ($location, $menu): Order {
        $order = Order::factory()->for($location)->create(['processed' => false]);
        OrderMenu::create([
            'order_id' => $order->getKey(),
            'menu_id' => $menu->getKey(),
            'quantity' => 1,
            'price' => 10,
            'subtotal' => 10,
        ]);

        return $order;
    });

    $orders->each(fn(Order $order) => $order->markAsPaymentProcessed());

    expect($stock->fresh()->quantity)->toBe(-2)
        ->and($stock->history()->where('state', Stock::STATE_SOLD)->count())->toBe(3);
});

it('locks the stock rows an order uses in id order before subtracting', function(): void {
    $order = Order::factory()->create();
    $menus = Menu::factory()->count(2)->hasAttached($order->location)->create();
    $stocks = $menus->map(fn(Menu $menu) => Stock::factory()
        ->for($order->location)
        ->for($menu, 'stockable')
        ->create(['quantity' => 10, 'is_tracked' => true]));

    // Order lines in reverse stock id order.
    foreach ($menus->reverse() as $menu) {
        OrderMenu::create([
            'order_id' => $order->getKey(),
            'menu_id' => $menu->getKey(),
            'quantity' => 2,
        ]);
    }

    $queries = [];
    DB::listen(function($query) use (&$queries): void {
        $queries[] = $query;
    });

    $order->subtractStock();

    $lockQuery = collect($queries)->first(fn($query): bool => str_contains($query->sql, 'for update')
        && str_contains($query->sql, (new Stock)->getTable()));

    expect($lockQuery)->not->toBeNull()
        ->and($lockQuery->sql)->toContain('order by `id` asc')
        ->and($lockQuery->sql)->toContain('in ('.$stocks->pluck('id')->sort()->implode(', ').')')
        ->and($stocks->map(fn(Stock $stock) => $stock->fresh()->quantity)->all())->toBe([8, 8]);
});

it('subtracts only ingredient stock when subtracting ingredient stock', function(): void {
    $order = Order::factory()->create();
    $bread = Ingredient::factory()->create(['name' => 'Bread']);
    $breadStock = Stock::factory()->for($order->location)->for($bread, 'stockable')
        ->create(['quantity' => 10, 'low_stock_alert' => false]);

    $menu = Menu::factory()->create();
    $menuStock = Stock::factory()->for($order->location)->for($menu, 'stockable')
        ->create(['quantity' => 10, 'low_stock_alert' => false]);
    $menu->syncIngredientUsage([['ingredient_id' => $bread->getKey(), 'quantity' => 2]]);

    OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $menu->getKey(),
        'quantity' => 3,
    ]);

    $order->subtractIngredientStock();

    expect($breadStock->refresh()->quantity)->toBe(4)
        ->and($menuStock->refresh()->quantity)->toBe(10);
});
