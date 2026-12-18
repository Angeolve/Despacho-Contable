<?php

namespace App\Policies;

use App\Models\FiscalEstimate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FiscalEstimatePolicy
{
    public function view(User $user, FiscalEstimate $estimate): Response
    {
        if ($estimate->fiscalCapture->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $user->hasVerifiedEmail() && $user->role?->name === Role::CLIENTE
            ? Response::allow() : Response::deny();
    }
}
