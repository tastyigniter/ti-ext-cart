<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Model;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Support\Carbon;

/**
 * Cart Model Class
 *
 * @property string $identifier
 * @property string $instance
 * @property string $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @mixin Model
 */
#[Table(name: 'igniter_cart_cart', key: 'identifier')]
#[WithoutIncrementing]
class Cart extends Model
{
    protected static $unguarded = true;

    public $timestamps = true;
}
