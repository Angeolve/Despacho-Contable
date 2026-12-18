<?php

namespace App\Services;

use App\Models\User;

class FiscalCaptureAccess
{
    public function allows(User $user): bool
    {
        $configuredId = config('fiscal.local_test_client_id');

        return app()->environment('local')
            && config('fiscal.local_test_enabled') === true
            && filter_var($configuredId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            && (int) $user->getKey() === (int) $configuredId;
    }
}
