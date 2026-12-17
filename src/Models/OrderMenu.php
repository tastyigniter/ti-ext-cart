<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Relations\BelongsTo;
use Igniter\Flame\Database\Relations\HasMany;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * OrderMenu Model
 *
 * @property int $order_menu_id
 * @property int $order_id
 * @property int $menu_id
 * @property string $name
 * @property int $quantity
 * @property float|null $price
 * @property float|null $subtotal
 * @property mixed|null $option_values
 * @property string|null $comment
 * @property Order $order
 * @property Menu $menu
 * @property Collection|OrderMenuOptionValue[] $menu_options
 * @method static BelongsTo|Order order()
 * @method static BelongsTo|Menu menu()
 * @method static HasMany|OrderMenuOptionValue menu_options()
 * @mixin Model
 */
#[Table(name: 'order_menus', key: 'order_menu_id')]
class OrderMenu extends Model
{
    public $guarded = [];

    public $relation = [
        'belongsTo' => [
            'order' => Order::class,
            'menu' => Menu::class,
        ],
        'hasMany' => [
            'menu_options' => OrderMenuOptionValue::class,
        ],
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'menu_id' => 'integer',
            'quantity' => 'integer',
            'price' => 'float',
            'subtotal' => 'float',
            'option_values' => 'array',
        ];
    }
}
