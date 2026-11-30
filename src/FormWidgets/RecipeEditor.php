<?php

declare(strict_types=1);

namespace Igniter\Cart\FormWidgets;

use Igniter\Admin\Classes\BaseFormWidget;
use Igniter\Admin\Classes\FormField;
use Igniter\Admin\Widgets\Form;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuOptionValue;
use Override;

/**
 * Recipe Editor
 *
 * Manages how much of each ingredient one portion of the model uses, in a modal.
 * Used where a nested repeater would be awkward, e.g. menu option value rows.
 * The model must use the ConsumesIngredients concern.
 *
 * @property Menu|MenuOptionValue $model
 */
class RecipeEditor extends BaseFormWidget
{
    public $form = 'recipe';

    #[Override]
    public function initialize(): void
    {
        $this->fillFromConfig([
            'form',
        ]);
    }

    #[Override]
    public function render(): string
    {
        $this->prepareVars();

        return $this->makePartial('recipeeditor/recipeeditor');
    }

    public function prepareVars(): void
    {
        $this->vars['field'] = $this->formField;
        $this->vars['summary'] = $this->getUsageSummary();
        $this->vars['previewMode'] = $this->previewMode || !$this->model->exists;
    }

    #[Override]
    public function getSaveValue(mixed $value): int
    {
        return FormField::NO_SAVE_DATA;
    }

    public function onLoadRecord(): string
    {
        return $this->makePartial('recipeeditor/form', [
            'formTitle' => lang('igniter.cart::default.ingredients.text_title_manage_ingredients'),
            'formDescription' => sprintf(
                lang('igniter.cart::default.ingredients.text_manage_ingredients_description'),
                e((string)$this->model->getStockableName()),
            ),
            'formWidget' => $this->makeRecipeFormWidget(),
        ]);
    }

    public function onSaveRecord(): array
    {
        $saveData = $this->makeRecipeFormWidget()->getSaveData();

        $this->model->syncIngredientUsage((array)array_get($saveData, 'ingredient_usage', []));

        flash()->success(lang('igniter.cart::default.ingredients.alert_ingredients_updated'))->now();

        $this->prepareVars();

        return [
            '~#'.$this->formField->getId('container') => $this->makePartial('recipeeditor/recipeeditor'),
        ];
    }

    protected function getUsageSummary(): string
    {
        return $this->model->ingredients
            ->map(function(Ingredient $ingredient): string {
                $quantity = (int)($ingredient->pivot->quantity ?? 0);
                if ($quantity <= 0) {
                    return $ingredient->name;
                }

                return trim(sprintf('%s × %s %s', $quantity, $ingredient->name, $ingredient->getStockableUnit()));
            })
            ->implode(', ');
    }

    protected function makeRecipeFormWidget(): Form
    {
        $widgetConfig = is_string($this->form)
            ? $this->loadConfig($this->form, ['form'], 'form') : $this->form;

        $widgetConfig['model'] = $this->model;
        $widgetConfig['alias'] = $this->alias.'RecipeEditor';
        $widgetConfig['arrayName'] = 'Recipe';
        // @phpstan-ignore method.notFound
        $widgetConfig['context'] = $this->controller->getFormContext();

        /** @var Form $widget */
        $widget = $this->makeWidget(Form::class, $widgetConfig);
        $widget->bindToController();

        $widget->previewMode = $this->previewMode;

        return $widget;
    }
}
