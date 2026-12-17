<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Model;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;

/**
 * MenuCategory Model Class
 *
 * @property int $menu_id
 * @property int $category_id
 * @mixin Model
 */
#[Table(name: 'menu_categories')]
#[WithoutIncrementing]
class MenuCategory extends Model
{
    public $relation = [
        'belongsTo' => [
            'menu' => [Menu::class],
            'category' => [Category::class],
        ],
    ];

    protected function casts(): array
    {
        return [
            'menu_id' => 'integer',
            'category_id' => 'integer',
        ];
    }
}
