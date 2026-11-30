<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\FormWidgets;

use Igniter\Admin\Classes\FormField;
use Igniter\Cart\FormWidgets\RecipeEditor;
use Igniter\Cart\Http\Controllers\MenuOptions;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\MenuOptionValue;

beforeEach(function(): void {
    $this->optionValue = MenuOptionValue::factory()->create(['name' => 'Extra cheese']);
    $this->cheese = Ingredient::factory()->create(['name' => 'Cheese', 'unit' => 'slice']);
    $this->salt = Ingredient::factory()->create(['name' => 'Salt']);
    $this->optionValue->syncIngredientUsage([
        ['ingredient_id' => $this->cheese->getKey(), 'quantity' => 2],
        ['ingredient_id' => $this->salt->getKey(), 'quantity' => 0],
    ]);

    $this->makeWidget = fn(MenuOptionValue $model): RecipeEditor => new RecipeEditor(
        resolve(MenuOptions::class),
        new FormField('ingredients', 'Ingredients'),
        ['model' => $model],
    );
    $this->widget = ($this->makeWidget)($this->optionValue);
});

it('initializes with config', function(): void {
    expect($this->widget->form)->toBe('recipe');
});

it('prepares vars with a usage summary', function(): void {
    $this->widget->prepareVars();

    expect($this->widget->vars['field'])->toBeInstanceOf(FormField::class)
        ->and($this->widget->vars['summary'])->toContain('2 × Cheese slice')
        ->and($this->widget->vars['summary'])->toContain('Salt')
        ->and($this->widget->vars['previewMode'])->toBeFalse();
});

it('is read only for unsaved models', function(): void {
    $widget = ($this->makeWidget)(new MenuOptionValue);

    expect($widget->render())->toContain(lang('igniter.cart::default.ingredients.text_save_first'));
});

it('renders the summary', function(): void {
    expect($this->widget->render())->toContain('Cheese');
});

it('gets save value', function(): void {
    expect($this->widget->getSaveValue('test'))->toBe(FormField::NO_SAVE_DATA);
});

it('loads record', function(): void {
    expect($this->widget->onLoadRecord())->toContain('Extra cheese');
});

it('saves record', function(): void {
    request()->request->set('Recipe', [
        'ingredient_usage' => [
            ['ingredient_id' => $this->cheese->getKey(), 'quantity' => 3],
        ],
    ]);

    expect($this->widget->onSaveRecord())->toBeArray()
        ->and($this->optionValue->fresh()->getIngredientUsage())->toBe([$this->cheese->getKey() => 3])
        ->and($this->optionValue->fresh()->ingredients)->toHaveCount(1);
});
