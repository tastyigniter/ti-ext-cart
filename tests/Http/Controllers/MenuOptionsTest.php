<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Controllers;

use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\MenuOption;

it('loads menu options page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.menu_options'))
        ->assertOk();
});

it('loads create menu option page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.menu_options', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit menu option page', function(): void {
    $menuOption = MenuOption::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]))
        ->assertOk();
});

it('loads menu option preview page', function(): void {
    $menuOption = MenuOption::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.menu_options', ['slug' => 'preview/'.$menuOption->getKey()]))
        ->assertOk();
});

it('updates menu option', function(): void {
    $menuOption = MenuOption::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]), [
            'MenuOption' => [
                'option_name' => 'Updated MenuOption',
                'display_type' => 'select',
                'values' => [
                    [
                        'option_id' => 1,
                        'price' => 10.00,
                        'name' => 'Option Value 1',
                        'priority' => 1,
                    ],
                ],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(MenuOption::find($menuOption->getKey()))->option_name->toBe('Updated MenuOption');
});

it('creates menu option with a new value row', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.cart.menu_options', ['slug' => 'create']), [
            'MenuOption' => [
                'option_name' => 'Created MenuOption',
                'display_type' => 'radio',
                'values' => [
                    [
                        'option_value_id' => '',
                        'option_id' => '',
                        'name' => 'New Value',
                        'price' => '1.50',
                        'priority' => '0',
                    ],
                ],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    $menuOption = MenuOption::firstWhere('option_name', 'Created MenuOption');
    expect($menuOption)->not->toBeNull()
        ->and($menuOption->option_values()->pluck('name')->all())->toBe(['New Value']);
});

it('deletes menu option', function(): void {
    $menuOption = MenuOption::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(MenuOption::find($menuOption->getKey()))->toBeNull();
});

it('keeps option value ingredient usage when saving the option form', function(): void {
    $menuOption = MenuOption::factory()->create(['display_type' => 'checkbox']);
    $optionValue = $menuOption->option_values()->create(['name' => 'Extra cheese', 'price' => 1]);
    $cheese = Ingredient::factory()->create(['name' => 'Cheese']);
    $optionValue->syncIngredientUsage([['ingredient_id' => $cheese->getKey(), 'quantity' => 2]]);

    actingAsSuperUser()
        ->get(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]))
        ->assertOk()
        ->assertSee('2 × Cheese', false);

    actingAsSuperUser()
        ->post(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]), [
            'MenuOption' => [
                'option_name' => 'Extras',
                'display_type' => 'checkbox',
                'values' => [
                    [
                        'option_value_id' => $optionValue->getKey(),
                        'option_id' => $menuOption->getKey(),
                        'price' => 1.00,
                        'name' => 'Extra cheese',
                    ],
                ],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect($optionValue->fresh()->getIngredientUsage())->toBe([$cheese->getKey() => 2]);
});

it('saves option value sku', function(): void {
    $menuOption = MenuOption::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menu_options', ['slug' => 'edit/'.$menuOption->getKey()]), [
            'MenuOption' => [
                'option_name' => 'Sauces',
                'display_type' => 'checkbox',
                'values' => [
                    ['option_id' => $menuOption->getKey(), 'price' => 1.00, 'name' => 'Ketchup', 'sku' => 'KETCHUP', 'priority' => 1],
                ],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(MenuOption::find($menuOption->getKey())->option_values->first())->sku->toBe('KETCHUP');
});
