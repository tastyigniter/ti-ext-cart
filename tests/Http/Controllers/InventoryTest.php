<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Controllers;

use Exception;
use Igniter\Cart\Http\Controllers\Inventory;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\Stock;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Facades\Location as LocationFacade;
use Igniter\Local\Models\Location;
use Mockery;
use ReflectionMethod;

it('loads inventory page', function(): void {
    Stock::factory()
        ->count(5)
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->get(route('igniter.cart.inventory'))
        ->assertOk();
});

it('marks selected stocks as out of stock indefinitely via bulk action', function(): void {
    $stock = Stock::factory()->create([
        'quantity' => 10,
        'is_tracked' => true,
    ]);
    $untrackedStock = Stock::factory()->create([
        'quantity' => 10,
        'is_tracked' => false,
    ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'code' => 'out_of_stock',
            'checked' => [$stock->getKey(), $untrackedStock->getKey()],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onBulkAction',
        ])
        ->assertOk();

    $stock = $stock->fresh();
    $untrackedStock = $untrackedStock->fresh();

    expect($stock->quantity)->toBe(10)
        ->and($stock->out_of_stock_type)->toBe(Stock::OOS_INDEFINITELY)
        ->and($stock->hasOutOfStockOverride())->toBeTrue()
        ->and($untrackedStock->quantity)->toBe(10)
        ->and($untrackedStock->out_of_stock_type)->toBeNull();
});

it('marks stock as out of stock indefinitely via override', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'indefinitely',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertOk();

    $fresh = $stock->fresh();
    expect($fresh->out_of_stock_type)->toBe(Stock::OOS_INDEFINITELY)
        ->and($fresh->out_of_stock_until)->toBeNull()
        ->and($fresh->quantity)->toBe(10);
});

it('marks stock as out of stock with duration via override', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'duration',
            'outOfStockDuration' => '60',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertOk();

    $fresh = $stock->fresh();
    expect($fresh->out_of_stock_type)->toBe(Stock::OOS_CUSTOM)
        ->and($fresh->out_of_stock_until)->not->toBeNull()
        ->and($fresh->quantity)->toBe(10);
});

it('marks stock as out of stock with custom date via override', function(): void {
    $until = now()->addHours(3)->format('Y-m-d\TH:i');

    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'custom',
            'outOfStockUntil' => $until,
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertOk();

    $fresh = $stock->fresh();
    expect($fresh->out_of_stock_type)->toBe(Stock::OOS_CUSTOM)
        ->and($fresh->out_of_stock_until)->not->toBeNull()
        ->and($fresh->quantity)->toBe(10);
});

it('rejects out of stock override with invalid type', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'invalid',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertInternalServerError();
});

it('rejects out of stock custom override with past date', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'custom',
            'outOfStockUntil' => now()->subHour()->format('Y-m-d\TH:i'),
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertInternalServerError();
});

it('rejects out of stock custom override without date', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'custom',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertInternalServerError();
});

it('marks stock as out of stock until closing time via override', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'closing',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertOk();

    $fresh = $stock->fresh();
    expect($fresh->out_of_stock_type)->toBe(Stock::OOS_CUSTOM)
        ->and($fresh->out_of_stock_until)->not->toBeNull()
        ->and($fresh->quantity)->toBe(10);
});

it('clears out of stock override', function(): void {
    $stock = Stock::factory()
        ->outOfStockIndefinitely()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
        ]);

    expect($stock->hasOutOfStockOverride())->toBeTrue();

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onClearOutOfStock',
        ])
        ->assertOk();

    $fresh = $stock->fresh();
    expect($fresh->out_of_stock_type)->toBeNull()
        ->and($fresh->out_of_stock_until)->toBeNull();
});

it('rejects out of stock custom override with invalid date string', function(): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'custom',
            'outOfStockUntil' => 'not-a-valid-date-string',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertInternalServerError();
});

it('fails closing out of stock when schedule resolution throws', function(): void {
    $reflection = new ReflectionMethod(Inventory::class, 'resolveClosingTime');

    $inventory = new Inventory;
    $type = 'closing';
    $stock = new Stock;
    $location = Mockery::mock(Location::class);
    $location->shouldReceive('newWorkingSchedule')->with('opening')->andThrow(new Exception('schedule failed'));
    $stock->setRelation('location', $location);

    expect(fn(): mixed => $reflection->invokeArgs($inventory, [&$type, $stock]))
        ->toThrow(ApplicationException::class);
});

it('scopes stock by assigned locations when finding stock for actions', function(): void {
    $location = Location::factory()->create();
    $stock = Stock::factory()
        ->for($location)
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 10,
            'is_tracked' => true,
        ]);

    LocationFacade::setCurrent($location);

    actingAsSuperUser()
        ->post(route('igniter.cart.inventory'), [
            'recordId' => $stock->getKey(),
            'outOfStockType' => 'indefinitely',
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onMarkOutOfStock',
        ])
        ->assertOk();

    expect($stock->fresh()->out_of_stock_type)->toBe(Stock::OOS_INDEFINITELY);
});

it('searches inventory by id, type or quantity', function(string $field): void {
    $stock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'quantity' => 98761,
            'is_tracked' => true,
        ]);
    $otherStock = Stock::factory()
        ->for(Menu::factory(), 'stockable')
        ->create([
            'stockable_type' => 'ingredients',
            'quantity' => 5,
            'is_tracked' => true,
        ]);

    $term = match ($field) {
        'id' => (string)$stock->getKey(),
        'type' => 'menus',
        'quantity' => '98761',
    };

    actingAsSuperUser();
    $controller = resolve(Inventory::class);
    $list = $controller->asExtension('ListController')->makeList();
    $list->setSearchTerm($term);
    $list->prepareVars();

    $ids = collect($list->vars['records']->items())->pluck('id');
    expect($ids)->toContain($stock->getKey())
        ->and($ids)->not->toContain($otherStock->getKey());
})->with(['id', 'type', 'quantity']);
