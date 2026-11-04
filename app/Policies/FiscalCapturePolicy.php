<?php

namespace App\Policies;

use App\Models\FiscalCapture;
use App\Models\Role;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use Illuminate\Auth\Access\Response;

class FiscalCapturePolicy
{
    public function __construct(private FiscalCaptureAccess $access) {}

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->role?->name === Role::CLIENTE
            && $this->access->allows($user);
    }

    public function view(User $user, FiscalCapture $capture): Response
    {
        if ($capture->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $this->create($user) ? Response::allow() : Response::deny();
    }

    public function update(User $user, FiscalCapture $capture): Response
    {
        return $this->view($user, $capture);
    }
}
