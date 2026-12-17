<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Model;
use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * OrderTotal Model
 *
 * @property int $order_total_id
 * @property int $order_id
 * @property string $code
 * @property string $title
 * @property float $value
 * @property int $priority
 * @property bool $is_summable
 * @mixin Model
 */
#[Table(name: 'order_totals', key: 'order_total_id')]
class OrderTotal extends Model
{
    public $guarded = [];

    public $relation = [
        'belongsTo' => [
            'order' => Order::class,
        ],
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'value' => 'float',
            'priority' => 'integer',
            'is_summable' => 'boolean',
        ];
    }
}
