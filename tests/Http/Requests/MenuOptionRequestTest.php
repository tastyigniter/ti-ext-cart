<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Requests;

use Igniter\Cart\Http\Requests\MenuOptionRequest;

it('returns correct attribute labels', function(): void {
    $request = new MenuOptionRequest;

    $attributes = $request->attributes();

    expect($attributes)->toHaveCount(8)
        ->and($attributes)->toHaveKey('option_name', lang('igniter.cart::default.menu_options.label_option_group_name'))
        ->and($attributes)->toHaveKey('display_type', lang('igniter.cart::default.menu_options.label_display_type'))
        ->and($attributes)->toHaveKey('is_required', lang('igniter.cart::default.menu_options.label_option_required'))
        ->and($attributes)->toHaveKey('min_selected', lang('igniter.cart::default.menu_options.label_min_selected'))
        ->and($attributes)->toHaveKey('max_selected', lang('igniter.cart::default.menu_options.label_max_selected'))
        ->and($attributes)->toHaveKey('locations.*', lang('igniter::admin.label_location'))
        ->and($attributes)->toHaveKey('values', lang('igniter.cart::default.menu_options.label_option_values'))
        ->and($attributes)->toHaveKey('values.*.sku', lang('igniter.cart::default.menu_options.label_option_sku'));
});

it('returns correct validation rules', function(): void {
    $request = new MenuOptionRequest;

    $rules = $request->rules();

    expect($rules)->toHaveCount(17)
        ->and($rules)->toHaveKey('option_name')
        ->and($rules)->toHaveKey('display_type')
        ->and($rules)->toHaveKey('is_required')
        ->and($rules)->toHaveKey('min_selected')
        ->and($rules)->toHaveKey('max_selected')
        ->and($rules)->toHaveKey('locations')
        ->and($rules)->toHaveKey('locations.*')
        ->and($rules)->toHaveKey('update_menu_prices')
        ->and($rules)->toHaveKey('values')
        ->and($rules)->toHaveKey('values.*.option_value_id')
        ->and($rules)->toHaveKey('values.*.option_id')
        ->and($rules)->toHaveKey('values.*.name')
        ->and($rules)->toHaveKey('values.*.price')
        ->and($rules)->toHaveKey('values.*.ingredients')
        ->and($rules)->toHaveKey('values.*.ingredients.*')
        ->and($rules)->toHaveKey('values.*.priority')
        ->and($rules['option_name'])->toContain('required', 'string', 'min:2', 'max:32')
        ->and($rules['display_type'])->toContain('required', 'alpha')
        ->and($rules['is_required'])->toContain('boolean')
        ->and($rules['min_selected'])->toContain('integer', 'lte:max_selected')
        ->and($rules['max_selected'])->toContain('integer', 'gte:min_selected')
        ->and($rules['locations'])->toContain('nullable', 'array')
        ->and($rules['locations.*'])->toContain('integer')
        ->and($rules['update_menu_prices'])->toContain('nullable', 'boolean')
        ->and($rules['values'])->toContain('required', 'array')
        ->and($rules['values.*.option_value_id'])->toContain('nullable', 'integer')
        ->and($rules['values.*.option_id'])->toContain('nullable', 'integer')
        ->and($rules['values.*.name'])->toContain('string')
        ->and($rules['values.*.price'])->toContain('nullable', 'currency')
        ->and($rules['values.*.ingredients'])->toContain('nullable', 'array')
        ->and($rules['values.*.ingredients.*'])->toContain('integer')
        ->and($rules['values.*.priority'])->toContain('integer')
        ->and($rules['values.*.sku'])->toContain('nullable', 'string', 'max:64', 'distinct');
});

it('adds a unique sku rule for each submitted option value', function(): void {
    $request = new MenuOptionRequest;
    $request->merge(['values' => [
        ['option_value_id' => 5, 'sku' => 'PLU-1'],
        ['sku' => 'PLU-2'],
    ]]);

    $rules = $request->rules();

    expect($rules)->toHaveKeys(['values.0.sku', 'values.1.sku'])
        ->and((string)$rules['values.0.sku'][4])->toBe('unique:menu_option_values,sku,"5",option_value_id')
        ->and((string)$rules['values.1.sku'][4])->toBe('unique:menu_option_values,sku,NULL,option_value_id');
});
