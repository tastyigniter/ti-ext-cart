<?php

declare(strict_types=1);

namespace Igniter\Cart\Models\Concerns;

use Igniter\Cart\Classes\IngredientDemand;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\OrderMenuOptionValue;
use Igniter\Cart\Models\Stock;
use Igniter\Cart\Models\StockHistory;
use Igniter\Flame\Exception\ApplicationException;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

trait ManagesOrderItems
{
    /**
     * Subtract cart item quantity from menu stock quantity
     *
     * Stock already reserved for this order at checkout (see reserveStock()) is not
     * subtracted again. Orders that never went through checkout (admin, API, POS)
     * are subtracted here unconditionally, since their payment has already been taken.
     */
    public function subtractStock(): void
    {
        if ($this->exists && $this->hasStockReservation()) {
            return;
        }

        $this->subtractStockMovements($this->collectStockMovements());
    }

    /**
     * Reserve stock for an order that is about to be paid for.
     *
     * Locks the order and the tracked stock rows it uses, checks there is enough of
     * every item, option value and ingredient, then records the movements as sold
     * against the order. Concurrent checkouts for the same stock are serialised by
     * the row locks, so only the ones that fit in the remaining stock succeed; the
     * rest fail here, before the customer is sent to the payment gateway.
     *
     * @throws ApplicationException when there is not enough stock
     */
    public function reserveStock(): void
    {
        if (!$this->exists || $this->processed) {
            return;
        }

        $this->unsetRelation('menus')->unsetRelation('menu_options');

        $movements = $this->collectStockMovements();
        if ($movements === []) {
            return;
        }

        DB::transaction(function() use ($movements): void {
            // Serialise with payment processing and reservation release on this order.
            if (static::query()->whereKey($this->getKey())->lockForUpdate()->value('processed')) {
                return;
            }

            $lockedStocks = $this->lockStocks(array_column($movements, 'stock_id'));

            if ($this->hasStockReservation()) {
                return;
            }

            $required = [];
            foreach ($movements as $movement) {
                $required[$movement['stock_id']] = ($required[$movement['stock_id']] ?? 0) + $movement['quantity'];
            }

            foreach ($required as $stockId => $quantity) {
                /** @var null|Stock $stock */
                $stock = $lockedStocks->get($stockId);
                if ($stock && !$stock->checkStock($quantity)) {
                    throw new ApplicationException(sprintf(
                        lang('igniter.cart::default.alert_low_on_stock'),
                        $stock->stockable_name,
                        $stock->hasOutOfStockOverride() ? 0 : max((int)$stock->quantity, 0),
                    ));
                }
            }

            foreach ($movements as $movement) {
                $lockedStocks->get($movement['stock_id'])?->updateStockSold($this->getKey(), $movement['quantity']);
            }
        }, 3);
    }

    /**
     * Give back the stock reserved for an order that was not paid for.
     * Does nothing once the order's payment has been processed.
     */
    public function releaseStockReservation(): bool
    {
        if (!$this->exists) {
            return false;
        }

        return DB::transaction(function(): bool {
            if (static::query()->whereKey($this->getKey())->lockForUpdate()->value('processed')) {
                return false;
            }

            $reservations = $this->stockReservationQuery()->get();
            if ($reservations->isEmpty()) {
                return false;
            }

            $lockedStocks = $this->lockStocks($reservations->pluck('stock_id')->all());

            $reservations->groupBy('stock_id')->each(function(Collection $rows, $stockId) use ($lockedStocks): void {
                $lockedStocks->get($stockId)?->restoreReservedQuantity((int)$rows->sum('quantity'));
            });

            StockHistory::query()->whereKey($reservations->modelKeys())->delete();

            return true;
        }, 3);
    }

    /**
     * Release stock held by unpaid orders whose reservation is older than the given minutes,
     * e.g. customers who were sent to an offsite gateway and never came back.
     */
    public static function releaseExpiredStockReservations(int $minutes): int
    {
        if ($minutes <= 0) {
            return 0;
        }

        $unpaidOrders = static::query()
            ->withoutGlobalScopes()
            ->where(function($query): void {
                $query->where('processed', false)->orWhereNull('processed');
            })
            ->select('order_id');

        return StockHistory::query()
            ->where('state', Stock::STATE_SOLD)
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->whereIn('order_id', $unpaidOrders)
            ->distinct()
            ->pluck('order_id')
            ->filter(fn($orderId): bool => (bool)static::query()->withoutGlobalScopes()->find($orderId)?->releaseStockReservation())
            ->count();
    }

    public function hasStockReservation(): bool
    {
        return $this->stockReservationQuery()->exists();
    }

    protected function stockReservationQuery()
    {
        return StockHistory::query()
            ->where('order_id', $this->getKey())
            ->where('state', Stock::STATE_SOLD);
    }

    /**
     * Lock stock rows in id order, so concurrent orders never deadlock on them.
     */
    protected function lockStocks(array $stockIds): Collection
    {
        $stockIds = array_values(array_unique($stockIds));
        sort($stockIds);

        return Stock::query()
            ->whereKey($stockIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Subtract the ingredients used by the order items and options from ingredient stock
     */
    public function subtractIngredientStock(): void
    {
        $this->subtractStockMovements($this->collectIngredientStockMovements());
    }

    /**
     * @param list<array{stock_id: int, quantity: int}> $movements
     */
    protected function subtractStockMovements(array $movements): void
    {
        if ($movements === []) {
            return;
        }

        DB::transaction(function() use ($movements): void {
            $lockedStocks = $this->lockStocks(array_column($movements, 'stock_id'));

            foreach ($movements as $movement) {
                $lockedStocks->get($movement['stock_id'])?->updateStockSold($this->getKey(), $movement['quantity']);
            }
        }, 3);
    }

    /**
     * @return list<array{stock_id: int, quantity: int}>
     */
    protected function collectStockMovements(): array
    {
        $movements = [];

        $this->getOrderMenus()->each(function($orderMenu) use (&$movements) {
            /** @var null|Menu $menu */
            $menu = Menu::find($orderMenu->menu_id);
            if (!$menu) {
                return true;
            }

            $movements[] = [
                'stock_id' => (int)$menu->getStockByLocation($this->location)->getKey(),
                'quantity' => (int)$orderMenu->quantity,
            ];

            $this->menu_options
                ->where('order_menu_id', $orderMenu->order_menu_id)
                ->each(function(OrderMenuOptionValue $orderMenuOption) use (&$movements) {
                    /** @var null|MenuItemOptionValue $menuItemOptionValue */
                    $menuItemOptionValue = MenuItemOptionValue::find($orderMenuOption->menu_option_value_id);
                    if (!$menuItemOptionValue) {
                        return true;
                    }

                    if (!$menuOptionValue = $menuItemOptionValue->option_value) {
                        return true;
                    }

                    $movements[] = [
                        'stock_id' => (int)$menuOptionValue->getStockByLocation($this->location)->getKey(),
                        'quantity' => (int)$orderMenuOption->quantity,
                    ];
                });
        });

        return array_merge($movements, $this->collectIngredientStockMovements());
    }

    /**
     * @return list<array{stock_id: int, quantity: int}>
     */
    protected function collectIngredientStockMovements(): array
    {
        return IngredientDemand::fromOrder($this)
            ->forLocation($this->location)
            ->map(fn(array $item): array => [
                'stock_id' => (int)$item['ingredient']->getStockByLocation($this->location)->getKey(),
                'quantity' => (int)$item['quantity'],
            ])
            ->all();
    }

    /**
     * Return all order menu by order_id
     */
    public function getOrderMenus(): Collection
    {
        return $this->menus;
    }

    /**
     * Return all order menu options by order_id
     */
    public function getOrderMenuOptions(): Collection
    {
        return $this->menu_options->groupBy('order_menu_id');
    }

    /**
     * Return all order menus merged with order menu options
     */
    public function getOrderMenusWithOptions(): Collection
    {
        $this->load('menus.menu_options.menu_option');

        return collect($this->menus)->map(function(OrderMenu $orderMenu): Arrayable {
            $historicalOptionNames = collect($orderMenu->option_values ?? [])
                ->mapWithKeys(function($menuOption, $optionKey): array {
                    $menuOptionId = data_get($menuOption, 'id')
                        ?? (is_numeric($optionKey) ? (int)$optionKey : null);
                    $menuOptionName = data_get($menuOption, 'name');

                    return $menuOptionId && $menuOptionName
                        ? [(string)$menuOptionId => $menuOptionName]
                        : [];
                });

            // Using an anonymous class to avoid setting grouped collection as a relation,
            // which would interfere with Eloquent's lazy loading
            return new class($orderMenu->toArray(), $historicalOptionNames) implements Arrayable
            {
                public function __construct(protected array $attributes, Collection $historicalOptionNames)
                {
                    $this->attributes['menu_options'] = collect($this->attributes['menu_options'] ?? [])
                        ->map(fn(array $orderMenuOptionValue): stdClass => (object)$orderMenuOptionValue)
                        ->groupBy(fn(object $orderMenuOptionValue): string => array_get($orderMenuOptionValue->menu_option ?? [], 'option_name')
                            ?? (string)$historicalOptionNames->get((string)($orderMenuOptionValue->menu_option_id ?? ''))
                            ?: lang('igniter.cart::default.orders.text_deleted_option'));
                }

                public function toArray(): array
                {
                    return $this->attributes;
                }

                public function __get(string $name): mixed
                {
                    return $this->attributes[$name] ?? null;
                }

                public function __isset(string $name): bool
                {
                    return isset($this->attributes[$name]);
                }
            };
        });
    }

    /**
     * Return all order totals by order_id
     */
    public function getOrderTotals(): Collection
    {
        return $this->totals->sortBy('priority');
    }

    /**
     * Add cart menu items to order by order_id
     */
    public function addOrderMenus(array $content): void
    {
        $this->menus()->delete();
        $this->menu_options()->delete();

        foreach ($content as $cartItem) {
            $orderMenu = $this->menus()->create([
                'menu_id' => $cartItem->id,
                'name' => $cartItem->name,
                'quantity' => $cartItem->qty,
                'price' => $cartItem->price,
                'subtotal' => $cartItem->subtotal,
                'comment' => $cartItem->comment,
                // Encoded once, by the model's json cast
                'option_values' => $cartItem->options,
            ]);

            if ($orderMenu && count($cartItem->options)) {
                $this->addOrderMenuOptions($orderMenu->getKey(), $cartItem->id, $cartItem->options);
            }
        }
    }

    /**
     * Add cart menu item options to menu and order by,
     * order_id and menu_id
     *
     * @return bool
     */
    protected function addOrderMenuOptions($orderMenuId, $menuId, $menuOptions)
    {
        foreach ($menuOptions as $menuOption) {
            foreach ($menuOption->values as $menuOptionValue) {
                $freeQty = $menuOptionValue->free_qty ?? 0;
                $chargeableQty = max(0, $menuOptionValue->qty - $freeQty);

                $this->menu_options()->create([
                    'order_menu_id' => $orderMenuId,
                    'menu_option_id' => $menuOption->id,
                    'menu_option_value_id' => $menuOptionValue->id,
                    'order_option_name' => $menuOptionValue->name,
                    'order_option_price' => $chargeableQty > 0 ? $menuOptionValue->price : 0,
                    'quantity' => $menuOptionValue->qty,
                    'free_qty' => $freeQty,
                ]);
            }
        }
    }

    /**
     * Add cart totals to order by order_id
     */
    public function addOrderTotals(array $totals = []): void
    {
        $idsToKeep = [];
        foreach ($totals as $total) {
            $orderTotal = $this->addOrUpdateOrderTotal($total);
            $idsToKeep[] = $orderTotal->getKey();
        }

        $this->totals()->whereNotIn('order_total_id', $idsToKeep)->delete();

        $this->calculateTotals();
    }

    public function addOrUpdateOrderTotal(array $total)
    {
        return $this->totals()->updateOrCreate([
            'code' => $total['code'],
        ], array_except($total, ['order_id', 'code']));
    }

    public function calculateTotals(): void
    {
        $subtotal = $this->menus()->sum('subtotal');
        $totalItems = $this->menus()->sum('quantity');

        $total = $this->totals()->where('is_summable', true)->sum('value');

        $orderTotal = max(0, $subtotal + $total);

        $this->totals()->where('code', 'subtotal')->update(['value' => $subtotal]);

        $this->totals()
            ->where('order_id', $this->getKey())
            ->where('code', 'total')
            ->update(['value' => $orderTotal]);

        $this->newQuery()->where('order_id', $this->getKey())->update([
            'total_items' => $totalItems,
            'order_total' => $orderTotal,
        ]);
    }
}
