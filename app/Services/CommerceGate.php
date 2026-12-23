<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;

class CommerceGate
{
    public function bank(): array
    {
        return config('commerce.bank');
    }

    public function bankReady(): bool
    {
        $bank = $this->bank();
        if (trim((string) $bank['name']) === '' || trim((string) $bank['beneficiary']) === ''
            || ! preg_match('/^[0-9]{8,18}$/D', (string) $bank['account'])
            || ! preg_match('/^[0-9]{18}$/D', (string) $bank['clabe'])) {
            return false;
        }

        $sum = 0;
        for ($index = 0; $index < 17; $index++) {
            $sum += (((int) $bank['clabe'][$index]) * [3, 7, 1][$index % 3]) % 10;
        }

        return (10 - $sum % 10) % 10 === (int) $bank['clabe'][17];
    }

    public function isDemo(): bool
    {
        return app()->environment('local')
            && config('commerce.local_demo_enabled') === true
            && filter_var(config('commerce.local_demo_client_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    public function isCommercial(): bool
    {
        return config('commerce.enabled') === true
            && config('commerce.prices_approved') === true
            && config('commerce.bank_verified') === true;
    }

    public function offers(): bool
    {
        return $this->bankReady() && ($this->isCommercial() || $this->isDemo());
    }

    public function allows(User $user): bool
    {
        return $user->role?->name === Role::CLIENTE && $user->hasVerifiedEmail()
            && $this->bankReady() && ($this->isCommercial()
            || ($this->isDemo() && (int) $user->id === (int) config('commerce.local_demo_client_id')));
    }
}
