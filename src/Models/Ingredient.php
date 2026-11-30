<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Cart\Models\Concerns\Stockable;
use Igniter\Flame\Database\Attach\HasMedia;
use Igniter\Flame\Database\Attach\Media;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Local\Models\Concerns\Locationable;
use Igniter\Local\Models\Location;
use Igniter\System\Models\Concerns\Switchable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Ingredients Model Class
 *
 * @property int $ingredient_id
 * @property string $name
 * @property string $description
 * @property bool $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $is_allergen
 * @property string|null $unit
 * @property-read mixed $stock_qty
 * @property-read Collection<int, Location> $locations
 * @property-read Collection<int, Stock> $stocks
 * @property-read null|object{quantity: int|string|null} $pivot
 * @method MorphMany<Stock, $this> stocks()
 * @property-read mixed $count_menus
 * @property-read Collection<int, Media> $media
 * @property-read int|null $media_count
 * @mixin Model
 */
class Ingredient extends Model
{
    use HasFactory;
    use HasMedia;
    use Locationable;
    use Stockable;
    use Switchable;

    public const string LOCATIONABLE_RELATION = 'locations';

    /**
     * @var string The database table name
     */
    protected $table = 'ingredients';

    /**
     * @var string The database table primary key
     */
    protected $primaryKey = 'ingredient_id';

    protected $guarded = [];

    protected $casts = [
        'is_allergen' => 'boolean',
    ];

    public $relation = [
        'morphToMany' => [
            'locations' => [Location::class, 'name' => 'locationable'],
        ],
        'morphedByMany' => [
            'menus' => [Menu::class, 'name' => 'ingredientable'],
            'menu_option_values' => [MenuOptionValue::class, 'name' => 'ingredientable'],
        ],
    ];

    public $mediable = ['thumb'];

    public $timestamps = true;

    //
    // Accessors & Mutators
    //

    public function getDescriptionAttribute($value): string
    {
        return strip_tags(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'));
    }

    public function getCountMenusAttribute($value)
    {
        return $this->menus()->count();
    }

    //
    // Scopes
    //

    public function scopeWhereHasMenus($query)
    {
        return $query->whereHas('menus')->whereIsEnabled();
    }

    public function scopeIsAllergen($query)
    {
        return $query->where('is_allergen', 1);
    }

    //
    // Stock
    //

    public function getStockableName()
    {
        return $this->name;
    }

    public function getStockableUnit(): ?string
    {
        return $this->unit ?: null;
    }

    /**
     * Quantity one portion uses, when loaded through a menu or option value relation.
     * Used as the row value of the ingredient usage repeater.
     */
    public function getQuantityAttribute(): ?int
    {
        return isset($this->pivot->quantity) ? (int)$this->pivot->quantity : null;
    }

    public function getIngredientDropdownOptions(): array
    {
        return static::dropdown('name')->all();
    }

    /**
     * Ingredients without assigned locations are available at every location.
     */
    public function appliesToLocation($location = null): bool
    {
        if (is_null($location) || $this->locations->isEmpty()) {
            return true;
        }

        $locationId = is_numeric($location) ? (int)$location : $location->getKey();

        return $this->locations->contains(fn(Location $model): bool => $model->getKey() === $locationId);
    }
}
