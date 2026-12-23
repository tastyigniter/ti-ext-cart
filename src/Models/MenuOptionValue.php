<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Cart\Models\Casts\CurrencyAmount;
use Igniter\Cart\Models\Concerns\ConsumesIngredients;
use Igniter\Cart\Models\Concerns\Stockable;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Traits\Sortable;
use Igniter\Flame\Database\Traits\Validation;
use Igniter\Flame\Support\RequestCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * MenuOptionValue Model Class
 *
 * @property int $option_value_id
 * @property int $option_id
 * @property string $name
 * @property string|null $sku
 * @property float|null $price
 * @property int $priority
 * @property int|null $menu_option_value_id
 * @property int|null $menu_option_id
 * @property float|null $override_price
 * @property bool|null $is_default
 * @property bool|null $is_enabled
 * @property int $free_quantity
 * @property string|null $display_type
 * @property-read mixed $stock_qty
 * @property-read Collection<int, Ingredient> $ingredients
 * @mixin Model
 */
#[Fillable(['option_id', 'name', 'sku', 'price', 'ingredients', 'priority'])]
#[Table(name: 'menu_option_values', key: 'option_value_id')]
class MenuOptionValue extends Model
{
    use ConsumesIngredients;
    use HasFactory;
    use Sortable;
    use Stockable {
        outOfStock as stockableOutOfStock;
    }
    use Validation;

    public $relation = [
        'belongsTo' => [
            'option' => [MenuOption::class],
        ],
        'morphToMany' => [
            'ingredients' => [Ingredient::class, 'name' => 'ingredientable', 'pivotKey' => 'quantity'],
        ],
    ];

    public $sortable = [
        'sortOrderColumn' => 'priority',
        'sortWhenCreating' => true,
    ];

    public $rules = [
        ['option_id', 'igniter.cart::default.menu_options.label_option_id', 'required|integer'],
        ['name', 'igniter.cart::default.menu_options.label_option_name', 'required|string|min:2|max:255'],
        ['price', 'igniter.cart::default.menu_options.label_option_price', 'required|currency|min:0'],
        ['sku', 'igniter.cart::default.menu_options.label_option_sku', 'nullable|string|max:64'],
        ['ingredients.*', 'igniter.cart::default.menus.label_ingredients', 'integer'],
    ];

    public static function getDropDownOptions()
    {
        return static::dropdown('name');
    }

    public function getAllergensOptions(): mixed
    {
        return $this->getIngredientsOptions();
    }

    public function getIngredientsOptions(): mixed
    {
        // Once per request, not per worker: ingredients added later would never show under Octane.
        return RequestCache::instance()->remember('igniter.cart.ingredientOptions', fn(): array => Ingredient::dropdown('name')->all());
    }

    public function getStockableName()
    {
        return $this->name;
    }

    public function getStockableLocations()
    {
        return $this->option?->locations;
    }

    /**
     * Out of stock when the option value's own tracked stock runs out
     * or any tracked ingredient it uses runs out.
     */
    public function outOfStock($location = null): bool
    {
        return $this->stockableOutOfStock($location) || $this->ingredientsOutOfStock($location);
    }

    //
    // Events
    //
    /**
     * Create new or update existing menu allergens
     *
     * @param array $allergenIds if empty all existing records will be deleted
     */
    public function addMenuAllergens(array $allergenIds = []): void
    {
        $this->syncIngredientUsage($allergenIds);
    }

    protected function casts(): array
    {
        return [
            'option_value_id' => 'integer',
            'option_id' => 'integer',
            'price' => CurrencyAmount::class,
            'priority' => 'integer',
        ];
    }
}
