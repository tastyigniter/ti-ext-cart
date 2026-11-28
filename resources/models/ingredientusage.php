<?php

$config['form']['fields'] = [
    'ingredient_id' => [
        'label' => 'lang:igniter.cart::default.menus.label_ingredient',
        'type' => 'select',
        'placeholder' => 'lang:igniter::admin.text_please_select',
        'options' => 'getIngredientDropdownOptions',
    ],
    'quantity' => [
        'label' => 'lang:igniter.cart::default.menus.label_ingredient_quantity',
        'type' => 'number',
        'default' => 1,
        'attributes' => [
            'min' => 0,
            'step' => 1,
        ],
    ],
];

return $config;
