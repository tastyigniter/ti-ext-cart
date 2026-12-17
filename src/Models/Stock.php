<?php

declare(strict_types=1);

namespace Igniter\Cart\Models;

use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Models\Concerns\Locationable;
use Igniter\Local\Models\Location;
use Igniter\System\Models\Concerns\SendsMailTemplate;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stocks Model Class
 *
 * @property int $id
 * @property int $location_id
 * @property int $stockable_id
 * @property string $stockable_type
 * @property string $stockable_type_name
 * @property string $stockable_name
 * @property int|null $quantity
 * @property bool $low_stock_alert
 * @property int $low_stock_threshold
 * @property bool $is_tracked
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $low_stock_alert_sent
 * @property string|null $out_of_stock_type
 * @property Carbon|null $out_of_stock_until
 * @mixin Model
 */
#[Guarded(['quantity'])]
#[Table(name: 'stocks')]
class Stock extends Model
{
    use HasFactory;
    use Locationable;
    use SendsMailTemplate;

    public const string STATE_NONE = 'none';

    public const string STATE_IN_STOCK = 'in_stock';

    public const string STATE_RECOUNT = 'recount';

    public const string STATE_RESTOCK = 'restock';

    public const string STATE_SOLD = 'sold';

    public const string STATE_RETURNED = 'returned';

    public const string STATE_WASTE = 'waste';

    public const string OOS_INDEFINITELY = 'indefinitely';

    public const string OOS_CUSTOM = 'custom';

    public $relation = [
        'belongsTo' => [
            'location' => Location::class,
        ],
        'hasMany' => [
            'history' => StockHistory::class,
        ],
        'morphTo' => [
            'stockable' => [],
        ],
    ];

    public $timestamps = true;

    protected array $stockableTypes = [
        'menus' => 'igniter.cart::default.stocks.text_stockable_type_menu',
        'menu_option_values' => 'igniter.cart::default.stocks.text_stockable_type_menu_option_value',
        'ingredients' => 'igniter.cart::default.stocks.text_stockable_type_ingredient',
    ];

    protected array $queryModifierFilters = [
        'location_id' => 'applyLocationId',
        'stockable_type' => 'whereStockableType',
        'search' => 'applySearch',
    ];

    protected array $queryModifierSorts = [
        'id asc', 'id desc',
        'quantity asc', 'quantity desc',
        'updated_at asc', 'updated_at desc',
        'created_at asc', 'created_at desc',
    ];

    public function getStockActionOptions(): array
    {
        return [
            self::STATE_NONE => 'lang:igniter.cart::default.stocks.text_action_none',
            self::STATE_IN_STOCK => 'lang:igniter.cart::default.stocks.text_action_in_stock',
            self::STATE_RETURNED => 'lang:igniter.cart::default.stocks.text_action_returned',
            self::STATE_WASTE => 'lang:igniter.cart::default.stocks.text_action_waste',
            self::STATE_RESTOCK => 'lang:igniter.cart::default.stocks.text_action_restock',
            self::STATE_RECOUNT => 'lang:igniter.cart::default.stocks.text_action_recount',
        ];
    }

    public function getStockableTypeNameAttribute(): string
    {
        return lang($this->stockableTypes[$this->stockable_type] ?? $this->stockable_type);
    }

    public function getStockableNameAttribute()
    {
        return $this->stockable ? $this->stockable->getStockableName() : '';
    }

    //
    // Scopes
    //

    public function scopeApplyLocationId($query, mixed $locationId)
    {
        $ids = is_array($locationId)
            ? $locationId
            : preg_split('/\s*,\s*/', (string)$locationId, -1, PREG_SPLIT_NO_EMPTY);

        $ids = array_values(array_unique(array_filter(
            array_map(static fn($id): int => (int)$id, $ids ?: []),
            static fn(int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return $query;
        }

        return count($ids) === 1
            ? $query->where('location_id', $ids[0])
            : $query->whereIn('location_id', $ids);
    }

    public function scopeWhereStockableType($query, string $type)
    {
        return $query->where('stockable_type', $type);
    }

    public function scopeApplySearch($query, mixed $search)
    {
        $search = trim((string)$search);
        if ($search === '') {
            return $query;
        }

        $like = '%'.$search.'%';

        return $query->where(function($builder) use ($like): void {
            $builder
                ->whereHasMorph('stockable', [Menu::class], function($stockable) use ($like): void {
                    $stockable->where('menu_name', 'like', $like);
                })
                ->orWhereHasMorph('stockable', [MenuOptionValue::class, Ingredient::class], function($stockable) use ($like): void {
                    $stockable->where('name', 'like', $like);
                });
        });
    }

    public function scopeApplyStockable($query, $model)
    {
        return $query->where('stockable_type', $model->getMorphClass())
            ->where('stockable_id', $model->getKey());
    }

    public function scopeWhereExpiredOverrides($query)
    {
        return $query->whereNotNull('out_of_stock_type')
            ->where('out_of_stock_type', '!=', self::OOS_INDEFINITELY)
            ->whereNotNull('out_of_stock_until')
            ->where('out_of_stock_until', '<=', now());
    }

    //
    // Helpers
    //

    public function updateStock(int $quantity, $state = null, array $options = []): bool
    {
        if ($this->shouldUpdateStock($state)) {
            $stockQty = $this->applyStockQuantity($state, $quantity);

            $history = StockHistory::createHistory($this, $quantity, $state, $options);

            if (in_array($state, [self::STATE_IN_STOCK, self::STATE_RESTOCK, self::STATE_RECOUNT])) {
                $this->low_stock_alert_sent = false;
                $this->saveQuietly();
            }

            if ($this->hasLowStock() && $this->shouldAlertOnLowStock()) {
                $this->mailSend('igniter.cart::mail.low_stock_alert', 'location');

                // Prevent duplicate low stock alerts
                $this->updateQuietly(['low_stock_alert_sent' => true]);
            }

            $this->fireSystemEvent('admin.stock.updated', [$history, $stockQty]);
        }

        return true;
    }

    public function updateStockSold(int $orderId, int $quantity): bool
    {
        return $this->updateStock($quantity, self::STATE_SOLD, [
            'order_id' => $orderId,
        ]);
    }

    /**
     * Put back stock reserved by an order that was never paid for.
     *
     * The caller removes the reservation's sold history, so no history is recorded here.
     */
    public function restoreReservedQuantity(int $quantity): int
    {
        $this->newQuery()->whereKey($this->getKey())->update([
            'quantity' => DB::raw(sprintf('COALESCE(quantity, 0) + (%d)', $quantity)),
            'updated_at' => $this->freshTimestamp(),
        ]);

        $this->quantity = (int)$this->newQuery()->whereKey($this->getKey())->value('quantity');
        $this->syncOriginalAttribute('quantity');

        return $this->quantity;
    }

    public function markAsOutOfStock(): bool
    {
        if ($this->is_tracked) {
            $this->quantity = 0;
            $this->saveQuietly();

            $this->fireSystemEvent('admin.stock.outOfStock', [$this]);

            return true;
        }

        throw new ApplicationException(sprintf(
            lang('igniter.cart::default.stocks.alert_stock_not_tracked'), $this->stockable_name,
        ));
    }

    public function checkStock(int $quantity): bool
    {
        if (!$this->is_tracked) {
            return true;
        }

        if ($this->hasOutOfStockOverride()) {
            return false;
        }

        return $this->quantity >= $quantity;
    }

    public function outOfStock(): bool
    {
        if ($this->hasOutOfStockOverride()) {
            return true;
        }

        return $this->is_tracked && $this->quantity <= 0;
    }

    public function hasOutOfStockOverride(): bool
    {
        if (is_null($this->out_of_stock_type)) {
            return false;
        }

        if ($this->out_of_stock_type === self::OOS_INDEFINITELY) {
            return true;
        }

        return $this->out_of_stock_until && $this->out_of_stock_until->isFuture();
    }

    public function applyOutOfStockOverride(string $type, ?Carbon $until = null): bool
    {
        if (!in_array($type, [self::OOS_INDEFINITELY, self::OOS_CUSTOM], true)) {
            throw new InvalidArgumentException('Invalid out of stock type: '.$type);
        }

        if ($type === self::OOS_CUSTOM && is_null($until)) {
            $type = self::OOS_INDEFINITELY;
        }

        if (!$this->is_tracked) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.stocks.alert_stock_not_tracked'), $this->stockable_name,
            ));
        }

        $this->out_of_stock_type = $type;
        $this->out_of_stock_until = $until;
        $this->saveQuietly();

        $this->fireSystemEvent('admin.stock.outOfStock', [$this]);

        return true;
    }

    public function clearOutOfStockOverride(): bool
    {
        $this->out_of_stock_type = null;
        $this->out_of_stock_until = null;
        $this->saveQuietly();

        return true;
    }

    public function getOutOfStockLabel(): ?string
    {
        if (!$this->hasOutOfStockOverride()) {
            return null;
        }

        if ($this->out_of_stock_type === self::OOS_INDEFINITELY || is_null($this->out_of_stock_until)) {
            return lang('igniter.cart::default.stocks.text_oos_indefinitely');
        }

        return sprintf(
            lang('igniter.cart::default.stocks.text_oos_until'),
            $this->out_of_stock_until->format('M j, g:i A')
        );
    }

    public function hasLowStock(): bool
    {
        return $this->low_stock_threshold && $this->low_stock_threshold >= $this->quantity;
    }

    protected function shouldUpdateStock($state): bool
    {
        if (!$this->is_tracked) {
            return false;
        }

        return strlen((string)$state) && $state !== self::STATE_NONE;
    }

    /**
     * Write the stock movement to the database and sync the model with the result.
     *
     * Relative movements are applied in SQL (quantity = quantity +/- n), so concurrent
     * movements on the same row never overwrite each other. Decrements are not clamped:
     * stock sold past zero goes negative, so overselling stays visible to staff.
     */
    protected function applyStockQuantity($state, int $quantity): int
    {
        $delta = match ($state) {
            self::STATE_IN_STOCK, self::STATE_RESTOCK => $quantity,
            self::STATE_SOLD, self::STATE_RETURNED, self::STATE_WASTE => -$quantity,
            default => null,
        };

        if (!$this->exists) {
            $this->quantity = is_null($delta) ? $this->computeStockQuantity($state, $quantity) : (int)$this->quantity + $delta;
            $this->saveQuietly();

            return $this->quantity;
        }

        $query = $this->newQuery()->whereKey($this->getKey());
        $query->update([
            'quantity' => is_null($delta)
                ? $this->computeStockQuantity($state, $quantity)
                : DB::raw(sprintf('COALESCE(quantity, 0) + (%d)', $delta)),
            'updated_at' => $this->freshTimestamp(),
        ]);

        $this->quantity = (int)$this->newQuery()->whereKey($this->getKey())->value('quantity');
        $this->syncOriginalAttribute('quantity');

        return $this->quantity;
    }

    protected function computeStockQuantity($state, int $quantity): int
    {
        return $state === self::STATE_RECOUNT ? max($quantity, 0) : 0;
    }

    protected function shouldAlertOnLowStock(): bool
    {
        if (!$this->low_stock_alert) {
            return false;
        }

        return !$this->low_stock_alert_sent;
    }

    public function mailGetRecipients($type): array
    {
        return [
            [$this->location->location_email, $this->location->location_name],
        ];
    }

    public function mailGetData(): array
    {
        return [
            'stock_name' => $this->stockable->getStockableName(),
            'stock_unit' => $this->stockable->getStockableUnit() ?? '',
            'location_name' => $this->location->location_name,
            'quantity' => $this->quantity,
            'low_stock_threshold' => $this->low_stock_threshold,
            'stock' => $this,
        ];
    }

    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'related_id' => 'integer',
            'quantity' => 'integer',
            'low_stock_alert' => 'boolean',
            'low_stock_alert_sent' => 'boolean',
            'low_stock_threshold' => 'integer',
            'is_tracked' => 'boolean',
            'out_of_stock_type' => 'string',
            'out_of_stock_until' => 'datetime',
        ];
    }
}
