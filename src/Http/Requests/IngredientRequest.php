<?php

declare(strict_types=1);

namespace Igniter\Cart\Http\Requests;

use Igniter\System\Classes\FormRequest;
use Override;

class IngredientRequest extends FormRequest
{
    #[Override]
    public function attributes(): array
    {
        return [
            'name' => lang('igniter::admin.label_name'),
            'description' => lang('igniter::admin.label_description'),
            'status' => lang('igniter::admin.label_status'),
            'is_allergen' => lang('igniter.cart::default.ingredients.label_allergen'),
            'unit' => lang('igniter.cart::default.ingredients.label_unit'),
            'locations.*' => lang('igniter::admin.column_location'),
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'between:2,255'],
            'description' => ['string', 'min:2'],
            'status' => ['boolean'],
            'is_allergen' => ['boolean'],
            'unit' => ['nullable', 'string', 'max:32'],
            'locations' => ['nullable', 'array'],
            'locations.*' => ['integer'],
        ];
    }
}
