<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    /**
     * Só um admin pode mudar o papel (role) de outro utilizador,
     * e nunca o seu próprio papel (ver Admin\UserController::update).
     */
    public function updateRole(User $authUser, User $user): bool
    {
        return $authUser->isAdmin() && $authUser->id !== $user->id;
    }
}
