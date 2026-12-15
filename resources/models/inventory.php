<?php

$config['list']['filter'] = [
    'search' => [
        'prompt' => 'lang:igniter.cart::default.stocks.text_filter_search',
        'mode' => 'all',
    ],
    'scopes' => [
        'stockable_type' => [
            'label' => 'lang:igniter.cart::default.stocks.text_filter_stockable_type',
            'type' => 'select',
            'conditions' => 'stockable_type = :filtered',
            'options' => [
                'menus' => 'lang:igniter.cart::default.stocks.text_stockable_type_menu',
                'menu_option_values' => 'lang:igniter.cart::default.stocks.text_stockable_type_menu_option_value',
                'ingredients' => 'lang:igniter.cart::default.stocks.text_stockable_type_ingredient',
            ],
        ],
    ],
];

$config['list']['toolbar'] = [];

$config['list']['bulkActions'] = [
    'out_of_stock' => [
        'label' => 'lang:igniter.cart::default.stocks.button_out_of_stock',
        'class' => 'btn btn-light',
        'data-request-confirm' => 'lang:igniter.cart::default.stocks.alert_warning_confirm',
    ],
];

$config['list']['columns'] = [
    'id' => [
        'label' => 'lang:igniter.cart::default.stocks.column_id',
        'type' => 'text',
        'searchable' => true,
    ],
    'stockable_type_name' => [
        'label' => 'lang:igniter.cart::default.stocks.column_stockable_type',
        'type' => 'text',
        'select' => 'stockable_type',
        'searchable' => true,
    ],
    'stockable_name' => [
        'label' => 'lang:igniter.cart::default.stocks.column_stockable_name',
        'type' => 'text',
    ],
    'location_name' => [
        'label' => 'lang:igniter::admin.column_location',
        'type' => 'text',
        'relation' => 'location',
        'select' => 'location_name',
        'locationAware' => true,
    ],
    'low_stock_threshold' => [
        'label' => 'lang:igniter.cart::default.stocks.column_low_stock_threshold',
        'type' => 'text',
    ],
    'quantity' => [
        'label' => 'lang:igniter.cart::default.stocks.column_quantity',
        'type' => 'number',
        'searchable' => true,
    ],
    'out_of_stock_status' => [
        'label' => 'lang:igniter.cart::default.stocks.column_stock_status',
        'type' => 'partial',
        'path' => 'inventory/stock_status_column',
        'sortable' => false,
        'searchable' => false,
        'cssClass' => 'overflow-visible',
    ],
];

return $config;
