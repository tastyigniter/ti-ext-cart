<?php

$config['form']['fields'] = [
    'ingredient_usage' => [
        'label' => 'lang:igniter.cart::default.menus.label_ingredients',
        'type' => 'repeater',
        'sortable' => false,
        'showAddButton' => true,
        'valueFrom' => 'ingredients',
        'form' => 'ingredientusage',
    ],
];

return $config;
