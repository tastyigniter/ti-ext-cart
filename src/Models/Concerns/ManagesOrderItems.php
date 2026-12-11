<?php

declare(strict_types=1);

namespace Igniter\Cart\Models\Concerns;

use Igniter\Cart\Classes\IngredientDemand;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\OrderMenuOptionValue;
use Igniter\Cart\Models\Stock;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

trait ManagesOrderItems
{
    /**
     * Subtract cart item quantity from menu stock quantity
     */
    public function subtractStock(): void
    {
        $this->subtractStockMovements($this->collectStockMovements());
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
            $stockIds = array_values(array_unique(array_column($movements, 'stock_id')));
            sort($stockIds);

            $lockedStocks = Stock::query()
                ->whereKey($stockIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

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
