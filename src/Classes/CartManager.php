<?php

declare(strict_types=1);

namespace Igniter\Cart\Classes;

use Exception;
use Igniter\Cart\Cart;
use Igniter\Cart\CartCondition;
use Igniter\Cart\CartItem;
use Igniter\Cart\Exceptions\InvalidRowIDException;
use Igniter\Cart\Models\CartSettings;
use Igniter\Cart\Models\Mealtime;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Igniter\Cart\Models\MenuItemOptionValue;
use Igniter\Coupons\Models\Coupon;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Classes\Location;
use Igniter\System\Actions\SettingsModel;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;

class CartManager
{
    public const int MAX_ITEM_COMMENT_LENGTH = 500;

    /**
     * @var Cart
     */
    protected $cart;

    /**
     * @var Location
     */
    protected $location;

    /**
     * @var CartSettings|SettingsModel
     */
    protected $settings;

    protected $menuItemCache = [];

    public function __construct()
    {
        $this->cart = App::make('cart');
        $this->location = App::make('location');
        $this->settings = CartSettings::instance();

        $this->loadCartConditions();
    }

    public function getCart()
    {
        return $this->cart;
    }

    public function setCart(Cart $cart): static
    {
        $this->cart = $cart;

        return $this;
    }

    public function cartInstance(int $locationId): Cart
    {
        return $this->cart->instance('location-'.$locationId);
    }

    public function getCartItem(string $rowId): CartItem
    {
        try {
            return $this->cart->get($rowId);
        } catch (InvalidRowIDException $e) {
            throw new ApplicationException(lang('igniter.cart::default.alert_no_menu_item_found'), previous: $e);
        }
    }

    public function findMenuItem($menuId)
    {
        if (!is_numeric($menuId)) {
            throw new ApplicationException(lang('igniter.cart::default.alert_no_menu_selected'));
        }

        if (array_key_exists($menuId, $this->menuItemCache)) {
            return $this->menuItemCache[$menuId];
        }

        return $this->menuItemCache[$menuId] = Menu::findBy($menuId, $this->location->current());
    }

    public function addCartItem($menuId, array $properties = [])
    {
        return $this->addOrUpdateCartItem(array_merge($properties, [
            'menuId' => $menuId,
        ]));
    }

    public function updateCartItem($rowId, array $properties = [])
    {
        return $this->addOrUpdateCartItem(array_merge($properties, [
            'rowId' => $rowId,
        ]));
    }

    public function addOrUpdateCartItem(array $postData)
    {
        $rowId = array_get($postData, 'rowId') ?: '';
        $menuId = array_get($postData, 'menuId');
        $quantity = array_get($postData, 'quantity', 1);
        $comment = array_get($postData, 'comment');
        $menuOptions = array_get($postData, 'menu_options', []);

        if ($quantity <= 0) {
            $this->removeCartItem($rowId);

            return null;
        }

        if (!is_null($comment) && (!is_string($comment) || mb_strlen($comment) > self::MAX_ITEM_COMMENT_LENGTH)) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_item_comment_too_long'), self::MAX_ITEM_COMMENT_LENGTH,
            ));
        }

        $this->validateLocation();

        $this->validateOrderTime();

        $menuItem = $menuId ? $this->findMenuItem($menuId) : null;
        $cartItem = $rowId ? $this->getCartItem($rowId) : null;
        if ($cartItem instanceof CartItem) {
            $menuItem = $cartItem->model;
        }

        if (!$menuItem) {
            $menuName = $cartItem?->name ?? (is_numeric($menuId) ? Menu::find($menuId)?->getBuyableName() : null);

            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_menu_not_found'),
                $menuName ?? (string)$menuId,
            ));
        }

        $this->validateCartMenuItem($menuItem, $quantity);

        $options = $this->prepareCartMenuItemOptions($menuItem->menu_options, $menuOptions);

        $this->validateIngredientStock($menuItem, $quantity, $options, $cartItem?->rowId);

        if (is_null($cartItem)) {
            return $this->cart->add($menuItem, $quantity, $options, $comment);
        }

        return $this->cart->update($cartItem->rowId, [
            'name' => $menuItem->getBuyableName(),
            'price' => $menuItem->getBuyablePrice(),
            'qty' => $quantity,
            'options' => $options,
            'comment' => $comment,
        ]);
    }

    public function removeCartItem(string $rowId): void
    {
        $this->getCartItem($rowId);

        $this->cart->remove($rowId);
    }

    public function updateCartItemQty(string $rowId, $quantityOrAction = 0): CartItem
    {
        $cartItem = $this->getCartItem($rowId);
        $menuItem = $this->findMenuItem($cartItem->id);

        if (!$menuItem) {
            return $this->cart->update($rowId, 0);
        }

        if ($quantityOrAction === 'plus') {
            $quantity = $cartItem->qty + $menuItem->minimum_qty;
        } elseif ($quantityOrAction === 'minus') {
            $quantity = max($cartItem->qty - $menuItem->minimum_qty, 0);
        } else {
            $quantity = $quantityOrAction > 1 ? $quantityOrAction : $cartItem->qty - $menuItem->minimum_qty;
        }

        return $this->cart->update($rowId, $quantity);
    }

    public function removeCondition($name): ?bool
    {
        return $this->cart->removeCondition($name);
    }

    public function applyCondition($name, array $metaData = [])
    {
        if (!$condition = $this->cart->getCondition($name)) {
            return false;
        }

        $condition->setMetaData($metaData);

        $this->cart->loadCondition($condition);

        return $condition;
    }

    public function applyCouponCondition($code)
    {
        /** @var null|array|CartCondition $condition */
        $condition = Event::dispatch('igniter.cart.beforeApplyCoupon', [$code], true);
        if (!is_array($condition) && $condition instanceof CartCondition) {
            return $condition;
        }

        if (strlen((string)$code) !== 0 && !Coupon::whereIsEnabled()->whereCodeAndLocation($code, $this->location->getId())->first()) {
            throw new ApplicationException(lang('igniter.cart::default.alert_coupon_invalid'));
        }

        return $this->applyCondition('coupon', ['code' => $code]);
    }

    protected function loadCartConditions()
    {
        $conditionManager = resolve(CartConditionManager::class);

        $conditions = $this->settings->get('conditions') ?: [];
        foreach ($conditions as $definition) {
            if (!(bool)array_get($definition, 'status', true)) {
                continue;
            }

            $definition['cartInstance'] = $this->cart->currentInstance();

            $className = array_get($definition, 'className', '');
            $condition = $conditionManager->makeCondition($className, $definition);

            $this->cart->loadCondition($condition);
        }
    }

    //
    //
    //

    public function validateCartMenuItem(Menu $menuItem, $quantity): void
    {
        $this->validateMenuItem($menuItem);

        $this->validateMenuItemMinQty($menuItem, $quantity);

        $this->validateMenuItemStockQty($menuItem, $quantity);

        $this->validateMenuItemLocation($menuItem);
    }

    /**
     * Returns the ids of the option groups hidden by their "Conditional On (Show When)"
     * values for the given selection, following the same rule as the theme's isVisible().
     * A group without linked values is always visible. A group with linked values is
     * visible only when one of them is chosen in a visible group, so a group revealed
     * by a value in a hidden group, or by its own values, stays hidden.
     *
     * @param Collection<int, MenuItemOption> $menuOptions
     * @param array<int|string, mixed> $selected menu_option_id => ['option_values' => list of ids, list of {id, qty} or keyed by id]
     * @return list<int>
     */
    public function getHiddenMenuOptionIds(Collection $menuOptions, array $selected): array
    {
        $menuOptions = $menuOptions->keyBy('menu_option_id');

        $chosenValueIds = $menuOptions->map(function(MenuItemOption $menuOption) use ($selected): array {
            $selectedOption = $selected[$menuOption->getKey()] ?? [];
            $optionValues = is_array($selectedOption) ? ($selectedOption['option_values'] ?? []) : [];

            return array_values(array_intersect(
                $this->getChosenOptionValueIds($optionValues),
                $menuOption->menu_option_values->pluck('menu_option_value_id')->map(fn($id): int => (int)$id)->all(),
            ));
        });

        $linkedValueIds = $menuOptions->map(fn(MenuItemOption $menuOption): array => array_map(
            intval(...), (array)$menuOption->linked_option_value_ids,
        ));

        $visibleIds = $linkedValueIds->filter(fn(array $ids): bool => $ids === [])->keys()->all();

        do {
            $chosenInVisible = $chosenValueIds->only($visibleIds)->flatten()->all();

            $revealedIds = $linkedValueIds
                ->except($visibleIds)
                ->filter(fn(array $ids): bool => array_intersect($ids, $chosenInVisible) !== [])
                ->keys()->all();

            $visibleIds = array_merge($visibleIds, $revealedIds);
        } while ($revealedIds !== []);

        return $menuOptions->keys()
            ->reject(fn($id): bool => in_array($id, $visibleIds))
            ->map(fn($id): int => (int)$id)
            ->values()->all();
    }

    /**
     * Accepts a list of ids, a list of {id, qty} or values keyed by id,
     * and returns the chosen ids. A value with a qty below 1 is not chosen.
     *
     * @return list<int>
     */
    protected function getChosenOptionValueIds(mixed $optionValues): array
    {
        if (!is_array($optionValues)) {
            $optionValues = [$optionValues];
        }

        $ids = [];
        foreach ($optionValues as $key => $value) {
            if (is_array($value)) {
                $id = $value['id'] ?? $key;
                $qty = (int)($value['qty'] ?? 1);
            } else {
                $id = $value === true ? $key : $value;
                $qty = 1;
            }

            if (is_numeric($id) && $qty > 0) {
                $ids[] = (int)$id;
            }
        }

        return array_values(array_unique($ids));
    }

    protected function prepareCartMenuItemOptions(Collection $menuOptions, array $selected)
    {
        $hiddenMenuOptionIds = $this->getHiddenMenuOptionIds($menuOptions, $selected);

        $selected = collect($selected);
        $menuOptions = $menuOptions->keyBy('menu_option_id')->sortBy('priority')
            ->reject(fn(MenuItemOption $menuOption): bool => in_array($menuOption->getKey(), $hiddenMenuOptionIds));

        return $menuOptions->map(function(MenuItemOption $menuOption) use ($selected): array|false {
            $selectedOption = $selected->get($menuOption->getKey());
            $selectedValues = array_filter((array)array_get($selectedOption, 'option_values', []));

            if (!in_array($menuOption->option->display_type, ['quantity', 'checkbox'])) {
                $selectedValues = array_filter($selectedValues, is_numeric(...));
            }

            $this->validateMenuItemOption($menuOption, $selectedValues);

            $menuOptionValues = $this->prepareCartItemOptionValues(
                $menuOption, $selectedValues,
            );

            return $menuOptionValues->isNotEmpty() ? [
                'id' => $menuOption->menu_option_id,
                'name' => $menuOption->option_name,
                'type' => $menuOption->display_type,
                'values' => $menuOptionValues->all(),
            ] : false;
        })->filter()->all();
    }

    protected function prepareCartItemOptionValues(MenuItemOption $menuOption, array $selectedValues)
    {
        $menuOptionValues = $menuOption->menu_option_values->keyBy('menu_option_value_id')->sortBy('priority');

        $menuOptionValues->each(fn(MenuItemOptionValue $value) => $value->setRelation('menu_option', $menuOption));

        $freeQtyMap = $this->allocateFreeQuantities($menuOption, $menuOptionValues, $selectedValues);

        return $menuOptionValues
            ->map(function(MenuItemOptionValue $optionValue) use ($selectedValues, $freeQtyMap) {
                $selectedIds = array_column($selectedValues, 'id') ?: $selectedValues;
                if (!in_array($optionValue->getKey(), $selectedIds)
                    && (array_get($selectedIds, $optionValue->getKey()) !== true
                        && !is_array(array_get($selectedIds, $optionValue->getKey())))) {
                    return;
                }

                $qty = (int)array_get($selectedValues, $optionValue->getKey().'.qty', 1);
                if ($qty < 1) {
                    return;
                }

                $freeQty = $freeQtyMap[$optionValue->getKey()] ?? 0;

                return [
                    'id' => $optionValue->menu_option_value_id,
                    'qty' => $qty,
                    'name' => $optionValue->name,
                    'price' => $freeQty >= $qty ? 0 : $optionValue->price,
                    'free_qty' => $freeQty,
                ];
            })->filter();
    }

    /**
     * Allocate free units to selected option values, in the order they were
     * selected, bounded by each value's own free_quantity budget and the
     * option group's optional shared free_quantity cap.
     *
     * @return array<int, int> menu_option_value_id => free units granted
     */
    protected function allocateFreeQuantities(MenuItemOption $menuOption, Collection $menuOptionValues, array $selectedValues): array
    {
        $remainingGroupCap = $menuOption->free_quantity > 0 ? $menuOption->free_quantity : null;

        $freeQtyMap = [];
        foreach ($this->selectedValueIdsInOrder($selectedValues) as $valueId) {
            $optionValue = $menuOptionValues->get($valueId);
            if (!$optionValue || $optionValue->free_quantity < 1) {
                continue;
            }

            $qty = (int)array_get($selectedValues, $valueId.'.qty', 1);

            $grantable = min($qty, $optionValue->free_quantity, $remainingGroupCap ?? PHP_INT_MAX);
            if ($grantable < 1) {
                continue;
            }

            $freeQtyMap[$valueId] = $grantable;

            if (!is_null($remainingGroupCap)) {
                $remainingGroupCap -= $grantable;
            }
        }

        return $freeQtyMap;
    }

    /**
     * Extract the selected option value IDs in the order the customer picked
     * them, regardless of whether $selectedValues is a flat list of IDs, a
     * list of {id, qty} entries, or a dict keyed by ID (booleans or {qty}).
     *
     * @return array<int, int>
     */
    protected function selectedValueIdsInOrder(array $selectedValues): array
    {
        $ids = array_column($selectedValues, 'id');
        if ($ids !== []) {
            return array_map(intval(...), $ids);
        }

        $isKeyedById = collect($selectedValues)->contains(fn($value): bool => $value === true || is_array($value));

        return array_map(intval(...), $isKeyedById ? array_keys($selectedValues) : array_values($selectedValues));
    }

    //
    //
    //

    public function validateContents(): void
    {
        if (!$this->cart->count()) {
            throw new ApplicationException(lang('igniter.cart::default.checkout.alert_no_menu_to_order'));
        }

        $unavailableItems = [];

        $this->cart->content()->each(function(CartItem $cartItem) use (&$unavailableItems): void {
            $menuItem = $this->findMenuItem($cartItem->id);

            if (!$menuItem) {
                $unavailableItems[] = $cartItem->name;
                $this->cart->remove($cartItem->rowId);

                return;
            }

            $this->validateCartMenuItem($menuItem, $cartItem->qty);

            $menuOptions = $menuItem->menu_options->keyBy('menu_option_id');

            $cartItem->options->each(function($cartItemOption) use ($menuOptions): void {
                throw_unless($menuItemOption = $menuOptions->get($cartItemOption->id), new ApplicationException(
                    lang('igniter.cart::default.alert_option_not_found'),
                ));

                $this->validateMenuItemOption(
                    $menuItemOption,
                    $cartItemOption->values->toArray(),
                );
            });
        });

        if ($unavailableItems !== []) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_menu_not_found'),
                implode(', ', $unavailableItems),
            ));
        }

        $this->validateIngredientDemand(IngredientDemand::fromCartItems($this->cart->content()));
    }

    public function validateLocation(): void
    {
        if (!$this->location->current()) {
            throw new ApplicationException(lang('igniter.local::default.alert_location_required'));
        }

        if ($this->location->orderTypeIsDelivery()
            && $this->location->requiresUserPosition()
            && (!$this->location->userPosition()->isValid() || !$this->location->checkDeliveryCoverage())
        ) {
            throw new ApplicationException(lang('igniter.local::default.alert_no_search_query'));
        }
    }

    public function validateOrderTime(): void
    {
        if (!$this->location->current()) {
            throw new ApplicationException(lang('igniter.local::default.alert_location_required'));
        }

        if ($this->location->checkNoOrderTypeAvailable()) {
            throw new ApplicationException(lang('igniter.local::default.alert_order_type_required'));
        }

        $orderType = $this->location->getOrderType();
        if (!$orderType || $orderType->isDisabled()) {
            throw new ApplicationException(sprintf(lang('igniter.local::default.alert_order_is_unavailable'),
                optional($orderType)->getLabel() ?? $this->location->orderType(),
            ));
        }

        if (!$this->location->checkOrderTime()) {
            throw new ApplicationException(sprintf(lang('igniter.cart::default.checkout.alert_outside_hours'),
                optional($orderType)->getLabel() ?? $this->location->orderType(),
            ));
        }
    }

    public function validateMenuItem(Menu $menuItem): void
    {
        // if menu mealtime is enabled and menu is outside mealtime
        if (!$menuItem->isAvailable($this->location->orderDateTime())) {
            throw new ApplicationException(
                sprintf(
                    lang('igniter.cart::default.alert_menu_not_within_mealtimes'),
                    $menuItem->menu_name,
                    strtolower((string)$menuItem->mealtimes->filter(fn(Mealtime $mealtime): bool => $mealtime->isEnabled())
                        ->pluck('description')
                        ->join(', ')),
                ),
            );
        }

        $orderType = $this->location->getOrderType();
        if ($menuItem->hasOrderTypeRestriction($orderType->getCode())) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_menu_order_type_restriction'),
                $menuItem->getBuyableName(),
                $orderType->getLabel(),
            ));
        }
    }

    public function validateMenuItemMinQty(Menu $menuItem, $quantity): void
    {
        if ($quantity == 0 || $menuItem->minimum_qty == 0) {
            return;
        }

        // if cart quantity is less than minimum quantity
        if (!$menuItem->checkMinQuantity($quantity)) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_qty_is_below_min_qty'), $menuItem->minimum_qty,
            ));
        }

        // Quantity is valid if its divisive by the minimum quantity
        if (($quantity % $menuItem->minimum_qty) > 0) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_qty_is_invalid'), $menuItem->minimum_qty,
            ));
        }
    }

    public function validateMenuItemStockQty(Menu $menuItem, $quantity): void
    {
        // checks if stock quantity is less than to zero
        if ($menuItem->outOfStock($this->location->getId())) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_out_of_stock'), $menuItem->menu_name,
            ));
        }

        // checks if stock quantity is less than the cart quantity
        if (!$menuItem->checkStockLevel($quantity, $this->location->getId())) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_low_on_stock'),
                $menuItem->menu_name,
                $menuItem->stocks->where('location_id', $this->location->getId())->value('quantity'),
            ));
        }
    }

    public function validateIngredientStock(Menu $menuItem, $quantity, array $options = [], ?string $replacingRowId = null): void
    {
        $cartItems = $this->cart->content()->reject(
            fn(CartItem $cartItem): bool => !is_null($replacingRowId) && $cartItem->rowId === $replacingRowId,
        );

        $demand = IngredientDemand::fromCartItems($cartItems)
            ->addCartLine($menuItem, (int)$quantity, $options);

        $this->validateIngredientDemand($demand);
    }

    public function validateIngredientDemand(IngredientDemand $demand): void
    {
        if ($demand->isEmpty()) {
            return;
        }

        if ($shortage = $demand->shortages($this->location->getId())[0] ?? null) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_ingredient_low_on_stock'),
                $shortage['name'],
                trim($shortage['available'].' '.$shortage['unit']),
            ));
        }
    }

    public function validateMenuItemOption(MenuItemOption $menuOption, $selectedValues): void
    {
        if ($menuOption->isRequired() && !$selectedValues) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_option_required'), $menuOption->option_name,
            ));
        }

        if ($menuOption->display_type == 'quantity') {
            $countSelected = (int)array_reduce($selectedValues, fn($qty, array $selectedValue): int => $qty + $selectedValue['qty']);
        } else {
            $countSelected = count($selectedValues);
        }

        if (($menuOption->min_selected > 0 || $menuOption->max_selected > 0) &&
            ($countSelected < $menuOption->min_selected || $countSelected > $menuOption->max_selected)
        ) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_option_selected'),
                $menuOption->option_name,
                $menuOption->min_selected,
                $menuOption->max_selected,
            ));
        }

        $availableOptionValueIds = $menuOption->menu_option_values->pluck('menu_option_value_id')->all();
        collect($selectedValues)->each(function($selectedValue) use ($availableOptionValueIds): void {
            $selectedId = array_get($selectedValue, 'id');
            if (is_numeric($selectedId) && !in_array($selectedId, $availableOptionValueIds)) {
                throw new ApplicationException(sprintf(
                    lang('igniter.cart::default.alert_option_value_not_found'),
                    array_get($selectedValue, 'name'),
                ));
            }
        });

        // Validate stock for each selected option value
        collect($selectedValues)->each(function($selectedValue) use ($menuOption): void {
            // The item dialog posts plain value ids; the cart stores {id, qty} entries
            $selectedId = is_array($selectedValue) ? array_get($selectedValue, 'id') : $selectedValue;
            if (!is_numeric($selectedId)) {
                return;
            }

            $menuItemOptionValue = $menuOption->menu_option_values->firstWhere('menu_option_value_id', $selectedId);
            if ($menuItemOptionValue && $menuItemOptionValue->option_value->outOfStock($this->location->getId())) {
                throw new ApplicationException(sprintf(
                    lang('igniter.cart::default.alert_out_of_stock'),
                    $menuItemOptionValue->name,
                ));
            }
        });
    }

    public function validateMenuItemLocation(Menu $menuItem): void
    {
        if ($menuItem->locations->isNotEmpty() &&
            !$menuItem->locations->keyBy('location_id')->has($this->location->getId())
        ) {
            throw new ApplicationException(sprintf(
                lang('igniter.cart::default.alert_menu_location_restricted'), $menuItem->menu_name,
            ));
        }
    }

    //
    //
    //

    public function cartTotalIsBelowMinimumOrder(): bool
    {
        return !$this->location->checkMinimumOrderTotal($this->cart->subtotal());
    }

    public function deliveryChargeIsUnavailable(): bool
    {
        return $this->location->orderTypeIsDelivery()
            && $this->location->deliveryAmount($this->cart->subtotal()) < 0;
    }

    //
    // Reorder
    //

    public function restoreWithOrderMenus(Collection $orderMenuItems)
    {
        $notes = [];

        foreach ($orderMenuItems as $orderMenu) {
            try {
                throw_unless($orderMenu->menu, new ApplicationException(sprintf(
                    lang('igniter.cart::default.alert_menu_not_found'),
                    $orderMenu->name,
                )));

                $this->validateCartMenuItem($orderMenu->menu, $orderMenu->quantity);

                $options = $this->prepareCartItemOptionsFromOrderMenu($orderMenu->menu, (array)($orderMenu->option_values ?? []), $notes);

                $this->cart->add($orderMenu->menu, $orderMenu->quantity, $options, $orderMenu->comment);
            } catch (Exception $ex) {
                $notes[] = $ex->getMessage();
            }
        }

        return $notes;
    }

    protected function prepareCartItemOptionsFromOrderMenu($menuModel, $optionValues, &$notes)
    {
        $cartOptions = [];
        foreach ($optionValues as $optionKey => $cartOption) {
            $cartOption = $cartOption instanceof Arrayable ? $cartOption->toArray() : (array)$cartOption;
            $menuOptionId = $cartOption['id'] ?? (is_numeric($optionKey) ? (int)$optionKey : null);
            if (!$menuOptionId || !$menuOption = $menuModel->menu_options->keyBy('menu_option_id')->get($menuOptionId)) {
                continue;
            }

            $cartOption['values'] = collect($cartOption['values'] ?? [])
                ->map(fn($cartOptionValue): array => $cartOptionValue instanceof Arrayable ? $cartOptionValue->toArray() : (array)$cartOptionValue)
                ->all();

            $cartOptions[] = [$menuOption, $cartOption];
        }

        // Drop choices for groups hidden by their "Conditional On" values given this order's selections.
        $hiddenMenuOptionIds = $this->getHiddenMenuOptionIds($menuModel->menu_options, collect($cartOptions)
            ->mapWithKeys(fn(array $item): array => [$item[0]->getKey() => ['option_values' => $item[1]['values']]])
            ->all(),
        );

        $options = [];
        foreach ($cartOptions as [$menuOption, $cartOption]) {
            if (in_array($menuOption->getKey(), $hiddenMenuOptionIds)) {
                continue;
            }

            $menuOptionId = $menuOption->getKey();

            try {
                $cartOptionValues = collect($cartOption['values']);

                $this->validateMenuItemOption($menuOption, $cartOptionValues->all());

                $cartOption['id'] = $menuOptionId;
                $cartOption['values'] = $cartOptionValues
                    ->filter(fn(array $cartOptionValue) => $menuOption->menu_option_values->keyBy('menu_option_value_id')->has($cartOptionValue['id'] ?? null))
                    ->all();

                $options[] = $cartOption;
            } catch (Exception $ex) {
                $notes[] = $ex->getMessage();
            }
        }

        return $options;
    }
}
