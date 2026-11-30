<?php

declare(strict_types=1);

namespace Igniter\Cart\Models\Concerns;

use Igniter\Cart\Models\Ingredient;
use Illuminate\Support\Collection;

/**
 * Shared by models whose `ingredients` relation pivot records how many
 * units of each ingredient one portion uses (a quantity of 0 is a label only).
 */
trait ConsumesIngredients
{
    /**
     * Ingredient usage rows set through the admin form, synced once the model is saved.
     */
    protected ?array $pendingIngredientUsage = null;

    public static function bootConsumesIngredients(): void
    {
        static::saved(function(self $model): void {
            $model->syncPendingIngredientUsage();
        });
    }

    /**
     * Ingredients one portion uses, excluding label-only (0 quantity) links.
     *
     * @return Collection<int, Ingredient>
     */
    public function getConsumedIngredients(): Collection
    {
        return $this->ingredients
            ->filter(fn(Ingredient $ingredient): bool => $this->getIngredientPivotQuantity($ingredient) > 0)
            ->values();
    }

    /**
     * @return array<int, int> ingredient_id => quantity used by one portion
     */
    public function getIngredientUsage(): array
    {
        return $this->getConsumedIngredients()
            ->mapWithKeys(fn(Ingredient $ingredient): array => [
                $ingredient->getKey() => $this->getIngredientPivotQuantity($ingredient),
            ])
            ->all();
    }

    /**
     * Whether any used ingredient is tracked and out of stock at the location.
     */
    public function ingredientsOutOfStock($location = null): bool
    {
        return $this->getConsumedIngredients()->contains(
            fn(Ingredient $ingredient): bool => $ingredient->appliesToLocation($location) && $ingredient->outOfStock($location),
        );
    }

    public function setIngredientUsageAttribute($value): void
    {
        $this->pendingIngredientUsage = (array)$value;
    }

    public function syncPendingIngredientUsage(): void
    {
        if (is_null($rows = $this->pendingIngredientUsage)) {
            return;
        }

        $this->pendingIngredientUsage = null;

        $this->syncIngredientUsage($rows);
    }

    /**
     * Sync linked ingredients from either a list of ingredient ids (existing
     * quantities are kept, new links are label only) or repeater rows
     * of ['ingredient_id' => int, 'quantity' => int].
     */
    public function syncIngredientUsage(array $rows = []): void
    {
        $this->ingredients()->sync($this->normalizeIngredientUsage($rows));

        $this->unsetRelation('ingredients');
    }

    protected function normalizeIngredientUsage(array $rows): array
    {
        $syncData = [];
        foreach ($rows as $row) {
            if (is_numeric($row)) {
                $syncData[(int)$row] = [];

                continue;
            }

            $ingredientId = array_get((array)$row, 'ingredient_id');
            if (!is_numeric($ingredientId)) {
                continue;
            }

            $syncData[(int)$ingredientId] = [
                'quantity' => max(0, (int)array_get((array)$row, 'quantity', 0)),
            ];
        }

        return $syncData;
    }

    protected function getIngredientPivotQuantity(Ingredient $ingredient): int
    {
        return (int)($ingredient->pivot->quantity ?? 0);
    }
}
