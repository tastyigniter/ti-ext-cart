<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Classes;

use Igniter\Cart\Classes\OrderPlacedChannel;
use Igniter\Local\Models\Location;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;

function staffWithPermissions(array $permissions): User
{
    return User::factory()->for(UserRole::factory()->state(['permissions' => $permissions]), 'role')->create();
}

it('allows super users on every location', function(): void {
    expect((new OrderPlacedChannel)->join(User::factory()->superUser()->create(), '1'))->toBeTrue();
});

it('refuses staff without the orders permission', function(): void {
    expect((new OrderPlacedChannel)->join(staffWithPermissions(['Admin.Menus' => 1]), '1'))->toBeFalse();
});

it('allows staff with no assigned locations on every location', function(): void {
    expect((new OrderPlacedChannel)->join(staffWithPermissions(['Admin.Orders' => 1]), '1'))->toBeTrue();
});

it('limits staff to their assigned locations', function(): void {
    $user = staffWithPermissions(['Admin.Orders' => 1]);
    $assigned = Location::factory()->create();
    $other = Location::factory()->create();
    $user->locations()->attach($assigned);
    $user->load('locations');

    expect((new OrderPlacedChannel)->join($user, (string)$assigned->getKey()))->toBeTrue()
        ->and((new OrderPlacedChannel)->join($user, (string)$other->getKey()))->toBeFalse();
});
