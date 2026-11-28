<?php

declare(strict_types=1);

namespace Igniter\Cart\Classes;

use Igniter\Cart\CartItem;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Cart\Models\Order;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\OrderMenuOptionValue;
use Igniter\Cart\Models\Stock;
use Illuminate\Support\Collection;

/**
 * Totals how many units of each ingredient a cart or an order uses.
 *
 * Menu item usage is multiplied by the item quantity, option value usage by
 * the option quantity and the item quantity. Free option quantities count too,
 * since they still use real ingredients.
 */
class IngredientDemand
{
    /** @var array<int, int> ingredient_id => quantity */
    protected array $quantities = [];

    /** @var array<int, Ingredient> */
    protected array $ingredients = [];

    /** @var array<int, null|MenuOptionValue> */
    protected array $optionValueCache = [];

    /**
     * @param iterable<CartItem> $cartItems
     */
    public static function fromCartItems(iterable $cartItems): self
    {
        $demand = new self;
        foreach ($cartItems as $cartItem) {
            if ($menuItem = $cartItem->model) {
                $demand->addCartLine($menuItem, (int)$cartItem->qty, $cartItem->options);
            }
        }

        return $demand;
    }

    public static function fromOrder(Order $order): self
    {
        $demand = new self;

        $order->getOrderMenus()->each(function(OrderMenu $orderMenu) use ($order, $demand): void {
            if ($menuItem = Menu::find($orderMenu->menu_id)) {
                $demand->addConsumer($menuItem, (int)$orderMenu->quantity);
            }

            $order->menu_options
                ->where('order_menu_id', $orderMenu->order_menu_id)
                ->each(function(OrderMenuOptionValue $orderMenuOption) use ($orderMenu, $demand): void {
                    $demand->addMenuItemOptionValue(
                        (int)$orderMenuOption->menu_option_value_id,
                        (int)$orderMenuOption->quantity * (int)$orderMenu->quantity,
                    );
                });
        });

        return $demand;
    }

    /**
     * Add one cart line: the menu item and its selected option values.
     *
     * @param iterable $options cart item options, as objects or prepared arrays with `values`
     */
    public function addCartLine(Menu $menuItem, int $quantity, iterable $options = []): static
    {
        $this->addConsumer($menuItem, $quantity);

        foreach ($options as $option) {
            foreach (data_get($option, 'values', []) as $optionValue) {
                $this->addMenuItemOptionValue(
                    (int)data_get($optionValue, 'id'),
                    (int)data_get($optionValue, 'qty', 1) * $quantity,
                );
            }
        }

        return $this;
    }

    public function addMenuItemOptionValue(int $menuOptionValueId, int $multiplier): static
    {
        if (($optionValue = $this->findOptionValue($menuOptionValueId)) instanceof MenuOptionValue) {
            $this->addConsumer($optionValue, $multiplier);
        }

        return $this;
    }

    public function addConsumer(Menu|MenuOptionValue $consumer, int $multiplier): static
    {
        if ($multiplier <= 0) {
            return $this;
        }

        foreach ($consumer->getConsumedIngredients() as $ingredient) {
            $ingredientId = $ingredient->getKey();
            $this->ingredients[$ingredientId] ??= $ingredient;
            $this->quantities[$ingredientId] = ($this->quantities[$ingredientId] ?? 0)
                + ((int)$ingredient->pivot->quantity * $multiplier);
        }

        return $this;
    }

    /**
     * @return array<int, int> ingredient_id => quantity
     */
    public function quantities(): array
    {
        return $this->quantities;
    }

    public function isEmpty(): bool
    {
        return $this->quantities === [];
    }

    /**
     * Ingredients (with the quantity needed) that apply to the location.
     *
     * @return Collection<int, array{ingredient: Ingredient, quantity: int}>
     */
    public function forLocation($location): Collection
    {
        return collect($this->quantities)
            ->map(fn(int $quantity, int $ingredientId): array => [
                'ingredient' => $this->ingredients[$ingredientId],
                'quantity' => $quantity,
            ])
            ->filter(fn(array $item): bool => $item['ingredient']->appliesToLocation($location))
            ->values();
    }

    /**
     * Tracked ingredients at the location without enough stock for this demand.
     *
     * @return array<int, array{ingredient: Ingredient, name: string, needed: int, available: int, unit: string}>
     */
    public function shortages($location): array
    {
        return $this->forLocation($location)
            ->map(function(array $item) use ($location): ?array {
                /** @var Ingredient $ingredient */
                $ingredient = $item['ingredient'];

                /** @var null|Stock $stock */
                $stock = $ingredient->getTrackableStocks($location)->first();
                if (!$stock || $stock->checkStock($item['quantity'])) {
                    return null;
                }

                return [
                    'ingredient' => $ingredient,
                    'name' => $ingredient->getStockableName(),
                    'needed' => $item['quantity'],
                    'available' => $stock->hasOutOfStockOverride() ? 0 : (int)$stock->quantity,
                    'unit' => (string)$ingredient->getStockableUnit(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function findOptionValue(int $menuOptionValueId): ?MenuOptionValue
    {
        if (!array_key_exists($menuOptionValueId, $this->optionValueCache)) {
            $this->optionValueCache[$menuOptionValueId] = MenuItemOptionValue::with('option_value.ingredients')
                ->find($menuOptionValueId)?->option_value;
        }

        return $this->optionValueCache[$menuOptionValueId];
    }
}
