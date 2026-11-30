<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Classes;

use Igniter\Cart\Classes\CartManager;
use Igniter\Cart\Classes\IngredientDemand;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuOption;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Stock;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Models\Location as LocationModel;

beforeEach(function(): void {
    $this->location = LocationModel::factory()->create();
    resolve('location')->setModel($this->location);

    $this->bread = Ingredient::factory()->create(['name' => 'Bread', 'unit' => 'slice', 'status' => 1]);
    $this->cheese = Ingredient::factory()->create(['name' => 'Cheese', 'unit' => null, 'status' => 1]);

    $this->breadStock = Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 5]);
    $this->cheeseStock = Stock::factory()->for($this->location)->for($this->cheese, 'stockable')->create(['quantity' => 3]);

    $this->sandwich = Menu::factory()->create(['menu_status' => 1]);
    $this->sandwich->syncIngredientUsage([
        ['ingredient_id' => $this->bread->getKey(), 'quantity' => 2],
        ['ingredient_id' => $this->cheese->getKey(), 'quantity' => 1],
    ]);

    $this->toast = Menu::factory()->create(['menu_status' => 1]);
    $this->toast->syncIngredientUsage([['ingredient_id' => $this->bread->getKey(), 'quantity' => 1]]);

    $this->manager = new CartManager;
});

it('adds an item when there are enough ingredients', function(): void {
    $item = $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 2]);

    expect($item->qty)->toBe(2);
});

it('blocks adding an item when a tracked ingredient would run short', function(): void {
    expect(fn() => $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 3]))
        ->toThrow(ApplicationException::class, sprintf(
            lang('igniter.cart::default.alert_ingredient_low_on_stock'), 'Bread', '5 slice',
        ));
});

it('adds up shared ingredients across cart lines', function(): void {
    $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 2]);

    expect(fn() => $this->manager->addCartItem($this->toast->getKey(), ['quantity' => 2]))
        ->toThrow(ApplicationException::class, sprintf(
            lang('igniter.cart::default.alert_ingredient_low_on_stock'), 'Bread', '5 slice',
        ));
});

it('excludes the row being updated from the cart total', function(): void {
    $item = $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 2]);

    $updated = $this->manager->updateCartItem($item->rowId, ['quantity' => 2, 'comment' => 'No butter']);

    expect($updated->comment)->toBe('No butter');
});

it('counts option value ingredients, multiplied by item quantity', function(): void {
    $option = MenuOption::factory()->create(['display_type' => 'checkbox']);
    $menuOption = $this->toast->menu_options()->create(['option_id' => $option->getKey()]);
    $extraCheese = MenuOptionValue::factory()->create(['option_id' => $option->getKey()]);
    $extraCheese->syncIngredientUsage([['ingredient_id' => $this->cheese->getKey(), 'quantity' => 1]]);
    $menuOptionValue = $menuOption->menu_option_values()->create(['option_value_id' => $extraCheese->getKey()]);

    expect(fn() => $this->manager->addCartItem($this->toast->getKey(), [
        'quantity' => 4,
        'menu_options' => [
            $menuOption->getKey() => ['option_values' => [$menuOptionValue->getKey()]],
        ],
    ]))->toThrow(ApplicationException::class, sprintf(
        lang('igniter.cart::default.alert_ingredient_low_on_stock'), 'Cheese', '3',
    ));
});

it('blocks adding an item whose tracked ingredient is out of stock', function(): void {
    $this->breadStock->updateStock(5, Stock::STATE_WASTE);

    expect(fn() => $this->manager->addCartItem($this->toast->getKey(), ['quantity' => 1]))
        ->toThrow(ApplicationException::class, sprintf(lang('igniter.cart::default.alert_out_of_stock'), $this->toast->menu_name));
});

it('validates ingredient stock for the whole cart at checkout', function(): void {
    $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 2]);
    $this->breadStock->updateStock(3, Stock::STATE_WASTE);

    expect(fn() => $this->manager->validateContents())
        ->toThrow(ApplicationException::class, sprintf(
            lang('igniter.cart::default.alert_ingredient_low_on_stock'), 'Bread', '2 slice',
        ));
});

it('passes checkout validation when there are enough ingredients', function(): void {
    $this->manager->addCartItem($this->sandwich->getKey(), ['quantity' => 1]);

    $this->manager->validateContents();

    expect($this->manager->getCart()->count())->toBe(1);
});

it('skips validation when the demand is empty', function(): void {
    $this->manager->validateIngredientDemand(new IngredientDemand);

    expect(true)->toBeTrue();
});
