<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Controllers;

use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;

it('loads menus page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.menus'))
        ->assertOk();
});

it('suggests importing the menu when the list is empty', function(): void {
    Menu::query()->delete();

    actingAsSuperUser()
        ->get(route('igniter.cart.menus'))
        ->assertOk()
        ->assertSee('data-menu-import-suggestion', false)
        ->assertSee(lang('igniter.cart::default.menus.text_import_suggestion'))
        ->assertSee(admin_url('igniterlabs/importexport/import_export'));
});

it('hides the menu import suggestion once records exist', function(): void {
    Menu::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.menus'))
        ->assertOk()
        ->assertDontSee('data-menu-import-suggestion', false);
});

it('loads create menu page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.menus', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit menu page', function(): void {
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]))
        ->assertOk();
});

it('loads menu preview page', function(): void {
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.menus', ['slug' => 'preview/'.$menu->getKey()]))
        ->assertOk();
});

it('updates menu', function(): void {
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]), [
            'Menu' => [
                'menu_name' => 'Updated Menu',
                'menu_price' => 10.00,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Menu::find($menu->getKey()))->menu_name->toBe('Updated Menu');
});

it('deletes menu', function(): void {
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(Menu::find($menu->getKey()))->toBeNull();
});

it('updates menu ingredient usage', function(): void {
    $menu = Menu::factory()->create();
    $bread = Ingredient::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]), [
            'Menu' => [
                'menu_name' => 'Sandwich',
                'menu_price' => 10.00,
                'ingredient_usage' => [
                    ['ingredient_id' => $bread->getKey(), 'quantity' => 2],
                ],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Menu::find($menu->getKey())->getIngredientUsage())->toBe([$bread->getKey() => 2]);
});

it('renders menu ingredient usage rows with ingredient models', function(): void {
    $menu = Menu::factory()->create();
    $bread = Ingredient::factory()->create(['name' => 'Rye bread']);
    $menu->syncIngredientUsage([['ingredient_id' => $bread->getKey(), 'quantity' => 4]]);

    actingAsSuperUser()
        ->get(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]))
        ->assertOk()
        ->assertSee('name="Menu[ingredient_usage][0][quantity]"', false)
        ->assertSee('value="4"', false);
});

it('saves menu sku', function(): void {
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]), [
            'Menu' => [
                'menu_name' => 'Burger',
                'menu_price' => 10.00,
                'sku' => 'BURGER-1',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Menu::find($menu->getKey()))->sku->toBe('BURGER-1');
});

it('rejects a menu sku already used by another menu', function(): void {
    Menu::factory()->create(['sku' => 'BURGER-1']);
    $menu = Menu::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.menus', ['slug' => 'edit/'.$menu->getKey()]), [
            'Menu' => [
                'menu_name' => 'Burger',
                'menu_price' => 10.00,
                'sku' => 'BURGER-1',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Menu::find($menu->getKey()))->sku->toBeNull();
});
