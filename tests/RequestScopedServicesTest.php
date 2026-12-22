<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests;

use Igniter\Cart\Classes\CartManager;
use Igniter\Cart\Classes\OrderManager;
use Illuminate\Support\Facades\Facade;

it('gives each request its own instance of the services that capture the customer, cart or location', function(string $abstract): void {
    // Resolved while a long-running worker boots, for example through octane.warm.
    $first = resolve($abstract);

    // What Laravel Octane does between two requests.
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();

    expect(resolve($abstract))->not->toBe($first);
})->with([
    'cart' => ['cart'],
    'CartManager' => [CartManager::class],
    'OrderManager' => [OrderManager::class],
]);
