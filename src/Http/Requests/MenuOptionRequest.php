<?php

declare(strict_types=1);

namespace Igniter\Cart\Http\Requests;

use Igniter\System\Classes\FormRequest;
use Illuminate\Validation\Rule;
use Override;

class MenuOptionRequest extends FormRequest
{
    #[Override]
    public function attributes(): array
    {
        return [
            'option_name' => lang('igniter.cart::default.menu_options.label_option_group_name'),
            'display_type' => lang('igniter.cart::default.menu_options.label_display_type'),
            'is_required' => lang('igniter.cart::default.menu_options.label_option_required'),
            'min_selected' => lang('igniter.cart::default.menu_options.label_min_selected'),
            'max_selected' => lang('igniter.cart::default.menu_options.label_max_selected'),
            'locations.*' => lang('igniter::admin.label_location'),
            'values' => lang('igniter.cart::default.menu_options.label_option_values'),
            'values.*.sku' => lang('igniter.cart::default.menu_options.label_option_sku'),
        ];
    }

    public function rules(): array
    {
        return array_merge([
            'option_name' => ['required', 'string', 'min:2', 'max:32'],
            'display_type' => ['required', 'alpha'],
            'is_required' => ['boolean'],
            'min_selected' => ['integer', 'lte:max_selected'],
            'max_selected' => ['integer', 'gte:min_selected'],
            'locations' => ['nullable', 'array'],
            'locations.*' => ['integer'],
            'update_menu_prices' => ['nullable', 'boolean'],
            'values' => ['required', 'array'],
            'values.*.option_value_id' => ['nullable', 'integer'],
            'values.*.option_id' => ['nullable', 'integer'],
            'values.*.name' => ['string'],
            'values.*.price' => ['nullable', 'currency'],
            'values.*.ingredients' => ['nullable', 'array'],
            'values.*.ingredients.*' => ['integer'],
            'values.*.priority' => ['integer'],
            'values.*.sku' => ['nullable', 'string', 'max:64', 'distinct'],
        ], $this->optionValueSkuRules());
    }

    protected function optionValueSkuRules(): array
    {
        $rules = [];
        foreach ((array)$this->input('values', []) as $index => $value) {
            $rules[sprintf('values.%s.sku', $index)] = [
                'nullable', 'string', 'max:64', 'distinct',
                Rule::unique('menu_option_values', 'sku')->ignore(array_get((array)$value, 'option_value_id'), 'option_value_id'),
            ];
        }

        return $rules;
    }
}
