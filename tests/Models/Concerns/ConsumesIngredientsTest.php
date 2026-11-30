<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Models\Concerns;

use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Stock;
use Igniter\Local\Models\Location;

beforeEach(function(): void {
    $this->location = Location::factory()->create();
    $this->menu = Menu::factory()->create();
    $this->bread = Ingredient::factory()->create(['name' => 'Bread', 'unit' => 'slice']);
    $this->cheese = Ingredient::factory()->create(['name' => 'Cheese']);
    $this->label = Ingredient::factory()->create(['name' => 'Gluten']);

    $this->menu->ingredients()->attach([
        $this->bread->getKey() => ['quantity' => 2],
        $this->cheese->getKey() => ['quantity' => 1],
        $this->label->getKey() => ['quantity' => 0],
    ]);
});

it('returns consumed ingredients without label only links', function(): void {
    expect($this->menu->getConsumedIngredients()->pluck('name')->sort()->values()->all())->toBe(['Bread', 'Cheese'])
        ->and($this->menu->getIngredientUsage())->toEqual([
            $this->bread->getKey() => 2,
            $this->cheese->getKey() => 1,
        ]);
});

it('exposes pivot quantity on ingredients for the admin form rows', function(): void {
    expect($this->menu->ingredients->pluck('quantity', 'ingredient_id')->all())->toEqual([
        $this->bread->getKey() => 2,
        $this->cheese->getKey() => 1,
        $this->label->getKey() => 0,
    ])->and((new Ingredient)->quantity)->toBeNull()
        ->and((new Ingredient)->getIngredientDropdownOptions())->toHaveKey($this->bread->getKey(), 'Bread');
});

it('syncs ingredient usage from repeater rows when saved', function(): void {
    $this->menu->ingredient_usage = [
        ['ingredient_id' => $this->bread->getKey(), 'quantity' => 3],
        ['ingredient_id' => $this->cheese->getKey(), 'quantity' => -2],
        ['ingredient_id' => '', 'quantity' => 1],
        ['quantity' => 1],
    ];

    expect($this->menu->getIngredientUsage())->toHaveCount(2);

    $this->menu->save();

    expect($this->menu->getIngredientUsage())->toEqual([$this->bread->getKey() => 3])
        ->and($this->menu->ingredients)->toHaveCount(2);
});

it('keeps existing quantities when syncing ingredient ids', function(): void {
    $tomato = Ingredient::factory()->create();

    $this->menu->addMenuIngredients([$this->bread->getKey(), $tomato->getKey()]);

    expect($this->menu->ingredients->pluck('pivot.quantity', 'ingredient_id')->all())->toEqual([
        $this->bread->getKey() => 2,
        $tomato->getKey() => 0,
    ]);
});

it('is not out of stock when ingredients are not tracked', function(): void {
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create([
        'is_tracked' => false,
        'quantity' => 0,
    ]);

    expect($this->menu->ingredientsOutOfStock($this->location))->toBeFalse()
        ->and($this->menu->outOfStock($this->location->getKey()))->toBeFalse();
});

it('is out of stock when a used tracked ingredient hits zero', function(): void {
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 0]);

    expect($this->menu->ingredientsOutOfStock($this->location->getKey()))->toBeTrue()
        ->and($this->menu->outOfStock($this->location->getKey()))->toBeTrue();
});

it('is not out of stock while a tracked ingredient has some stock left', function(): void {
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 1]);

    expect($this->menu->outOfStock($this->location->getKey()))->toBeFalse();
});

it('ignores label only ingredients that are out of stock', function(): void {
    Stock::factory()->for($this->location)->for($this->label, 'stockable')->create(['quantity' => 0]);

    expect($this->menu->ingredientsOutOfStock($this->location))->toBeFalse();
});

it('is out of stock when a used ingredient has an out of stock override', function(): void {
    Stock::factory()->for($this->location)->for($this->cheese, 'stockable')
        ->outOfStockIndefinitely()->create(['quantity' => 10]);

    expect($this->menu->ingredientsOutOfStock($this->location))->toBeTrue();
});

it('ignores ingredients not stocked at the location', function(): void {
    $this->bread->locations()->attach(Location::factory()->create());
    Stock::factory()->for($this->location)->for($this->bread, 'stockable')->create(['quantity' => 0]);

    expect($this->menu->ingredientsOutOfStock($this->location))->toBeFalse();
});

it('marks menu option values out of stock when an ingredient runs out', function(): void {
    $optionValue = MenuOptionValue::factory()->create();
    $optionValue->addMenuAllergens([$this->cheese->getKey()]);
    $optionValue->syncIngredientUsage([['ingredient_id' => $this->cheese->getKey(), 'quantity' => 1]]);
    Stock::factory()->for($this->location)->for($this->cheese, 'stockable')->create(['quantity' => 0]);

    expect($optionValue->outOfStock($this->location->getKey()))->toBeTrue()
        ->and(MenuOptionValue::factory()->create()->outOfStock($this->location->getKey()))->toBeFalse();
});
