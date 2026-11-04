<?php

namespace App\Services;

use App\Models\User;

class FiscalCaptureAccess
{
    public function allows(User $user): bool
    {
        // No commercial authorization exists yet. Test doubles belong only in tests.
        return false;
    }
}
