<?php

return [
    'store_id' => env('SSLCOMMERZ_STORE_ID'),
    'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
    'mode' => env('SSLCOMMERZ_MODE', 'sandbox'),
    'timeout' => (int) env('SSLCOMMERZ_TIMEOUT', 30),
    'frontend_url' => env('STOREFRONT_URL'),
];
