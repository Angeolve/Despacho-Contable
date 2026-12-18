<?php

return [
    'fiscal_year' => 2025,

    // Operational limits enforced by fiscal capture server validation.
    'max_employers' => 10,
    'max_deductions' => 50,

    // Temporary Sprint 3D integration gate. Keep both values unset outside a local test.
    'local_test_enabled' => filter_var(env('WBALANCE_FISCAL_LOCAL_TEST_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'local_test_client_id' => env('WBALANCE_FISCAL_LOCAL_TEST_CLIENT_ID'),
];
