<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Review;
use App\Models\User;

/**
 * Avaliações são públicas para leitura; só quem a escreveu a pode
 * editar ou apagar.
 */
class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Review $review): bool
    {
        // Avaliações são públicas para qualquer utilizador autenticado.
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Review $review): bool
    {
        return $user->id === $review->reviewer_id;
    }

    public function delete(User $user, Review $review): bool
    {
        return $user->id === $review->reviewer_id;
    }
}
