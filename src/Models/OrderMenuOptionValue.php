<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Model;
use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * OrderMenuOptionValue Model
 *
 * @property int $order_option_id
 * @property int $order_id
 * @property string $order_option_name
 * @property float|null $order_option_price
 * @property int $order_menu_id
 * @property int $menu_option_id
 * @property int $menu_option_value_id
 * @property int|null $quantity
 * @property int $free_qty
 * @property-read mixed $order_option_category
 * @mixin Model
 */
#[Table(name: 'order_menu_options', key: 'order_option_id')]
class OrderMenuOptionValue extends Model
{
    public $guarded = [];

    public $appends = ['order_option_category'];

    public $relation = [
        'belongsTo' => [
            'order' => Order::class,
            'order_menu' => OrderMenu::class,
            'menu_option' => MenuItemOption::class,
            'menu_option_value' => MenuItemOptionValue::class,
        ],
    ];

    public function getOrderOptionCategoryAttribute()
    {
        return $this->menu_option->option_name
            ?? lang('igniter.cart::default.orders.text_deleted_option');
    }

    protected function casts(): array
    {
        return [
            'order_menu_id' => 'integer',
            'menu_option_id' => 'integer',
            'menu_option_value_id' => 'integer',
            'quantity' => 'integer',
            'order_option_price' => 'float',
            'free_qty' => 'integer',
        ];
    }
}
