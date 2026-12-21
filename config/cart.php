<?php

declare(strict_types=1);

use Igniter\Cart\Models\Cart;

return [

    /*
    |--------------------------------------------------------------------------
    | Cart database settings
    |--------------------------------------------------------------------------
    |
    | Here you can set the model that the cart should use when
    | storing and restoring a cart.
    |
    */

    'model' => Cart::class,

    /*
    |--------------------------------------------------------------------------
    | Stock reservation timeout
    |--------------------------------------------------------------------------
    |
    | Stock is reserved when the customer proceeds to payment. Reservations
    | of orders still unpaid after this many minutes are released back to
    | stock. Set to 0 to never release them automatically.
    |
    */

    'stockReservationTimeout' => 5,
];
