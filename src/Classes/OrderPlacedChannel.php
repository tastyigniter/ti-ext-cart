<?php

declare(strict_types=1);

namespace Igniter\Cart\Classes;

use Igniter\User\Models\User;

/**
 * Authorizes staff to listen for the paid orders of a location.
 */
class OrderPlacedChannel
{
    public const string NAME = 'igniter.order-placed.{locationId}';

    public function join(User $user, int|string $locationId): bool
    {
        if (!$user->hasPermission('Admin.Orders')) {
            return false;
        }

        if ($user->isSuperUser()) {
            return true;
        }

        // Staff without assigned locations can access every location
        $assignedIds = $user->locations->modelKeys();

        return $assignedIds === [] || in_array((int)$locationId, array_map(intval(...), $assignedIds), true);
    }
}
