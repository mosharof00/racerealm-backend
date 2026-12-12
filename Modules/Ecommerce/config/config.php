<?php

return [
    'name' => 'Ecommerce',

    // Points / rewards configuration (admin-editable via /ecommerce/points-config -> .env)
    'points_per_dollar' => (int) env('POINTS_PER_DOLLAR', 10),
    'points_redemption_enabled' => (bool) env('POINTS_REDEMPTION_ENABLED', true),
    'min_points_redeem' => (int) env('MIN_POINTS_REDEEM', 1),

    // Delivery / shipping configuration (admin-editable via /ecommerce/settings -> .env)
    'delivery_charge' => (float) env('DELIVERY_CHARGE', 0.00),
    'free_delivery_threshold' => (float) env('FREE_DELIVERY_THRESHOLD', 0.00),
    'delivery_enabled' => (bool) env('DELIVERY_ENABLED', true),

    // MASTER FEATURE FLAGS -- Turn any feature off to hide its UI, skip routes/validation, omit API fields
    'features' => [
        'variable_products' => (bool) env('SHOP_VARIABLE_PRODUCTS', true),
        'downloadable' => (bool) env('SHOP_DOWNLOADABLE', false),
        'virtual' => (bool) env('SHOP_VIRTUAL', false),
        'attributes' => (bool) env('SHOP_ATTRIBUTES', true),
        'inventory' => (bool) env('SHOP_INVENTORY', true),
        'reviews' => (bool) env('SHOP_REVIEWS', true),
        'seo' => (bool) env('SHOP_SEO', false),
        'tax' => (bool) env('SHOP_TAX', true),
        'gallery' => (bool) env('SHOP_GALLERY', false),
        'featured_image' => (bool) env('SHOP_FEATURED_IMAGE', true),
        'short_description' => (bool) env('SHOP_SHORT_DESC', false),
        'wishlist' => (bool) env('SHOP_WISHLIST', true),
        'promo_codes' => (bool) env('SHOP_PROMO', false),
        'points_redemption' => (bool) env('POINTS_REDEMPTION_ENABLED', true),
        'cash_checkout' => (bool) env('SHOP_CASH_CHECKOUT', true),
        'tags' => (bool) env('SHOP_TAGS', true),
    ],

    // Currency and stock threshold settings
    'currency' => env('SHOP_CURRENCY', 'USD'),
    'currency_symbol' => env('SHOP_CURRENCY_SYMBOL', '$'),
    'low_stock_threshold' => (int) env('SHOP_LOW_STOCK', 5),
];
