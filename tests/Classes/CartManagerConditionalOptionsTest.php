<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Classes;

use Igniter\Cart\CartItemOption;
use Igniter\Cart\CartItemOptions;
use Igniter\Cart\CartItemOptionValue;
use Igniter\Cart\CartItemOptionValues;
use Igniter\Cart\Classes\CartConditionManager;
use Igniter\Cart\Classes\CartManager;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\MenuOption;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Order;
use Igniter\Coupons\CartConditions\Coupon;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Models\Location as LocationModel;
use Mockery;

function createConditionalOptionGroup(Menu $menu, string $displayType, array $values, array $attributes = [], array $linkedValueIds = []): MenuItemOption
{
    $option = MenuOption::factory()->create(['display_type' => $displayType]);
    $menuOption = $menu->menu_options()->create(array_merge([
        'option_id' => $option->getKey(),
        'is_required' => true,
    ], $attributes));

    foreach ($values as $name => $price) {
        $optionValue = MenuOptionValue::factory()->create(['option_id' => $option->getKey(), 'name' => $name, 'price' => $price]);
        $menuOption->menu_option_values()->create(['option_value_id' => $optionValue->getKey()]);
    }

    if ($linkedValueIds !== []) {
        $menuOption->linkedOptionValues()->attach($linkedValueIds);
    }

    return $menuOption->fresh(['menu_option_values']);
}

function conditionalOptionValue(MenuItemOption $menuOption, string $name): MenuItemOptionValue
{
    return $menuOption->menu_option_values->first(fn(MenuItemOptionValue $value): bool => $value->name === $name);
}

beforeEach(function(): void {
    $this->location = LocationModel::factory()->create();
    resolve('location')->setModel($this->location);
    $conditionManager = Mockery::mock(CartConditionManager::class);
    $conditionManager->shouldReceive('listRegisteredConditions')->andReturn([]);
    $conditionManager->shouldReceive('makeCondition')->andReturn(new Coupon(['label' => 'Coupon', 'name' => 'coupon']));
    app()->instance(CartConditionManager::class, $conditionManager);

    $this->manager = new CartManager;

    // Required "Size" (6 pcs / 12 pcs), a required "Sauce" shown only for 6 pcs
    // and a required "Sauces" (pick 2) shown only for 12 pcs.
    $this->menu = Menu::factory()->create(['menu_price' => 10]);
    $this->size = createConditionalOptionGroup($this->menu, 'radio', ['6 pcs' => 0, '12 pcs' => 5], ['priority' => 1]);
    $this->six = conditionalOptionValue($this->size, '6 pcs');
    $this->twelve = conditionalOptionValue($this->size, '12 pcs');
    $this->sauce = createConditionalOptionGroup($this->menu, 'radio', ['BBQ' => 1, 'Ranch' => 1], ['priority' => 2], [$this->six->getKey()]);
    $this->sauces = createConditionalOptionGroup($this->menu, 'checkbox', ['Buffalo' => 2, 'Garlic' => 2, 'Honey' => 2], [
        'priority' => 3, 'min_selected' => 2, 'max_selected' => 2,
    ], [$this->twelve->getKey()]);
});

it('adds the 6 pcs size with its sauce and without the hidden sauces group', function(): void {
    $item = $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->six->getKey()],
            $this->sauce->getKey() => ['option_values' => conditionalOptionValue($this->sauce, 'BBQ')->getKey()],
        ],
    ]);

    expect($item->options->pluck('id')->all())->toBe([$this->size->getKey(), $this->sauce->getKey()])
        ->and($item->subtotal())->toBe(11.0);
});

it('adds the 12 pcs size with its sauces and without the hidden sauce group', function(): void {
    $item = $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => [$this->twelve->getKey()]],
            $this->sauces->getKey() => ['option_values' => [
                conditionalOptionValue($this->sauces, 'Buffalo')->getKey(),
                conditionalOptionValue($this->sauces, 'Garlic')->getKey(),
            ]],
        ],
    ]);

    expect($item->options->pluck('id')->all())->toBe([$this->size->getKey(), $this->sauces->getKey()])
        ->and($item->subtotal())->toBe(19.0);
});

it('still requires the size group without asking for the hidden groups', function(): void {
    expect(fn() => $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_option_required'), $this->size->option_name,
    ));
});

it('still requires the sauce group when 6 pcs is chosen', function(): void {
    expect(fn() => $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->six->getKey()],
        ],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_option_required'), $this->sauce->option_name,
    ));
});

it('still requires the sauces group when 12 pcs is chosen', function(): void {
    expect(fn() => $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->twelve->getKey()],
        ],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_option_required'), $this->sauces->option_name,
    ));
});

it('hides a group revealed by a value in a group that is itself hidden', function(): void {
    $bbq = conditionalOptionValue($this->sauce, 'BBQ');
    $dip = createConditionalOptionGroup($this->menu, 'radio', ['Extra dip' => 3], ['priority' => 4], [$bbq->getKey()]);

    // 12 pcs hides Sauce, so a BBQ value sent anyway must not reveal (or require) Dip.
    $item = $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->twelve->getKey()],
            $this->sauce->getKey() => ['option_values' => $bbq->getKey()],
            $this->sauces->getKey() => ['option_values' => [
                conditionalOptionValue($this->sauces, 'Buffalo')->getKey(),
                conditionalOptionValue($this->sauces, 'Honey')->getKey(),
            ]],
        ],
    ]);

    expect($item->options->pluck('id')->all())->toBe([$this->size->getKey(), $this->sauces->getKey()]);

    // 6 pcs shows Sauce, BBQ then shows Dip, which is required.
    expect(fn() => $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->six->getKey()],
            $this->sauce->getKey() => ['option_values' => $bbq->getKey()],
        ],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_option_required'), $dip->option_name,
    ));
});

it('still enforces min and max selected on a visible conditional group', function(): void {
    expect(fn() => $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->twelve->getKey()],
            $this->sauces->getKey() => ['option_values' => [conditionalOptionValue($this->sauces, 'Buffalo')->getKey()]],
        ],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_option_selected'), $this->sauces->option_name, 2, 2,
    ));
});

it('drops values sent for a hidden group so they add no price', function(): void {
    $item = $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->six->getKey()],
            $this->sauce->getKey() => ['option_values' => conditionalOptionValue($this->sauce, 'Ranch')->getKey()],
            $this->sauces->getKey() => ['option_values' => [
                conditionalOptionValue($this->sauces, 'Buffalo')->getKey(),
                conditionalOptionValue($this->sauces, 'Garlic')->getKey(),
                conditionalOptionValue($this->sauces, 'Honey')->getKey(),
            ]],
        ],
    ]);

    expect($item->options->pluck('id')->all())->not->toContain($this->sauces->getKey())
        ->and($item->subtotal())->toBe(11.0);
});

it('returns hidden group ids for every selection format', function(): void {
    $menuOptions = $this->menu->fresh()->menu_options;
    $sixId = $this->six->getKey();

    expect($this->manager->getHiddenMenuOptionIds($menuOptions, []))
        ->toEqualCanonicalizing([$this->sauce->getKey(), $this->sauces->getKey()])
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [$this->size->getKey() => ['option_values' => $sixId]]))
        ->toBe([$this->sauces->getKey()])
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [$this->size->getKey() => ['option_values' => [$sixId]]]))
        ->toBe([$this->sauces->getKey()])
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [$this->size->getKey() => ['option_values' => [['id' => $sixId, 'qty' => 1]]]]))
        ->toBe([$this->sauces->getKey()])
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [$this->size->getKey() => ['option_values' => [$sixId => ['qty' => 2]]]]))
        ->toBe([$this->sauces->getKey()])
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [$this->size->getKey() => ['option_values' => [$sixId => true]]]))
        ->toBe([$this->sauces->getKey()]);
});

it('treats a zero qty, a value from another group and a self-linked group as not chosen', function(): void {
    $sixId = $this->six->getKey();
    $selfLinked = createConditionalOptionGroup($this->menu, 'checkbox', ['Loop' => 1], ['priority' => 5]);
    $selfLinked->linkedOptionValues()->attach(conditionalOptionValue($selfLinked, 'Loop')->getKey());
    $menuOptions = $this->menu->fresh()->menu_options;

    expect($this->manager->getHiddenMenuOptionIds($menuOptions, [
        $this->size->getKey() => ['option_values' => [$sixId => ['qty' => 0]]],
    ]))->toContain($this->sauce->getKey())
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [
            $this->size->getKey() => ['option_values' => [['id' => $sixId, 'qty' => 0]]],
        ]))->toContain($this->sauce->getKey())
        // 6 pcs belongs to Size, so sending it under another group cannot reveal Sauce.
        ->and($this->manager->getHiddenMenuOptionIds($menuOptions, [
            $selfLinked->getKey() => ['option_values' => [$sixId, conditionalOptionValue($selfLinked, 'Loop')->getKey()]],
        ]))->toContain($this->sauce->getKey(), $selfLinked->getKey());
});

it('passes the checkout re-check for a cart item with a hidden required group', function(): void {
    $this->manager->addCartItem($this->menu->getKey(), [
        'quantity' => 1,
        'menu_options' => [
            $this->size->getKey() => ['option_values' => $this->six->getKey()],
            $this->sauce->getKey() => ['option_values' => conditionalOptionValue($this->sauce, 'BBQ')->getKey()],
        ],
    ]);

    $this->manager->validateContents();

    expect($this->manager->getCart()->content())->toHaveCount(1);
});

it('drops choices for hidden groups when reordering', function(): void {
    $order = Order::factory()->create();
    $makeValue = fn(MenuItemOptionValue $value): CartItemOptionValue => CartItemOptionValue::fromArray([
        'id' => $value->getKey(), 'name' => $value->name, 'price' => $value->price, 'qty' => 1,
    ]);

    $order->addOrderMenus([
        (object)[
            'id' => $this->menu->getKey(),
            'name' => $this->menu->menu_name,
            'qty' => 1,
            'price' => 10,
            'subtotal' => 10,
            'comment' => '',
            'options' => CartItemOptions::make([
                CartItemOption::fromArray([
                    'id' => $this->size->getKey(),
                    'name' => $this->size->option_name,
                    'values' => CartItemOptionValues::make([$makeValue($this->six)]),
                ]),
                CartItemOption::fromArray([
                    'id' => $this->sauce->getKey(),
                    'name' => $this->sauce->option_name,
                    'values' => CartItemOptionValues::make([$makeValue(conditionalOptionValue($this->sauce, 'BBQ'))]),
                ]),
                CartItemOption::fromArray([
                    'id' => $this->sauces->getKey(),
                    'name' => $this->sauces->option_name,
                    'values' => CartItemOptionValues::make([$makeValue(conditionalOptionValue($this->sauces, 'Honey'))]),
                ]),
            ]),
        ],
    ]);

    $notes = $this->manager->restoreWithOrderMenus($order->getOrderMenus());

    $cartItem = $this->manager->getCart()->content()->first();

    expect($notes)->toBe([])
        ->and($cartItem->options->pluck('id')->all())->toBe([$this->size->getKey(), $this->sauce->getKey()]);
});
