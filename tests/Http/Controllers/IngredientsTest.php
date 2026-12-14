<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Controllers;

use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Stock;
use Igniter\Local\Models\Location;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;

it('loads ingredients page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.ingredients'))
        ->assertOk();
});

it('lets staff with the ingredients permission open the ingredients page', function(): void {
    $role = UserRole::factory()->create(['permissions' => ['Admin.Allergens' => 1]]);
    $user = User::factory()->create(['user_role_id' => $role->getKey(), 'super_user' => false]);

    $this->actingAs($user, 'igniter-admin')
        ->get(route('igniter.cart.ingredients'))
        ->assertOk();
});

it('loads create ingredient page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.cart.ingredients', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit ingredient page', function(): void {
    $ingredient = Ingredient::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.ingredients', ['slug' => 'edit/'.$ingredient->getKey()]))
        ->assertOk();
});

it('loads ingredient preview page', function(): void {
    $ingredient = Ingredient::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.cart.ingredients', ['slug' => 'preview/'.$ingredient->getKey()]))
        ->assertOk();
});

it('updates ingredient', function(): void {
    $ingredient = Ingredient::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.ingredients', ['slug' => 'edit/'.$ingredient->getKey()]), [
            'Ingredient' => [
                'name' => 'Updated Ingredient',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(Ingredient::find($ingredient->getKey()))->name->toBe('Updated Ingredient');
});

it('deletes ingredient', function(): void {
    $ingredient = Ingredient::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.ingredients', ['slug' => 'edit/'.$ingredient->getKey()]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(Ingredient::find($ingredient->getKey()))->toBeNull();
});

it('updates ingredient unit and locations', function(): void {
    // Re-register the model.afterSave hook that syncs relation values in this test app
    Ingredient::flushEventListeners();

    $ingredient = Ingredient::factory()->create();
    $location = Location::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.cart.ingredients', ['slug' => 'edit/'.$ingredient->getKey()]), [
            'Ingredient' => [
                'name' => 'Bread',
                'unit' => 'slice',
                'locations' => [$location->getKey()],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    $ingredient = Ingredient::find($ingredient->getKey());

    expect($ingredient->unit)->toBe('slice')
        ->and($ingredient->locations->pluck('location_id')->all())->toBe([$location->getKey()]);
});

it('lists ingredients with stock levels', function(): void {
    $ingredient = Ingredient::factory()->create(['name' => 'Tracked bread', 'unit' => 'slice']);
    Stock::factory()->for($ingredient, 'stockable')->create(['quantity' => 12]);
    Ingredient::factory()->create(['name' => 'Untracked salt']);

    actingAsSuperUser()
        ->get(route('igniter.cart.ingredients'))
        ->assertOk()
        ->assertSee('12 slice');
});
