<?php

return [
    'enabled' => filter_var(env('WBALANCE_CONTRACTING_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'prices_approved' => filter_var(env('WBALANCE_PRICES_APPROVED', false), FILTER_VALIDATE_BOOLEAN),
    'bank_verified' => filter_var(env('WBALANCE_BANK_VERIFIED', false), FILTER_VALIDATE_BOOLEAN),
    'local_demo_enabled' => filter_var(env('WBALANCE_COMMERCE_LOCAL_DEMO_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'local_demo_client_id' => env('WBALANCE_COMMERCE_LOCAL_DEMO_CLIENT_ID'),
    'bank' => [
        'name' => env('WBALANCE_BANK_NAME', ''),
        'beneficiary' => env('WBALANCE_BANK_BENEFICIARY', ''),
        'account' => env('WBALANCE_BANK_ACCOUNT', ''),
        'clabe' => env('WBALANCE_BANK_CLABE', ''),
    ],
    'vat_rate_basis_points' => 1600,
    'receipt_max_kib' => 5120,
];
