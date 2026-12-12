<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

/**
 * Subscrições. O admin passa em tudo no Gate::before (AppServiceProvider),
 * por isso aqui só há regras de cliente e de barbeiro.
 */
class SubscriptionPolicy
{
    // Listagem de todos os subscritores: só admin.
    public function viewAny(User $user): bool
    {
        return false;
    }

    // O cliente vê a sua.
    public function view(User $user, Subscription $subscription): bool
    {
        return $user->id === $subscription->user_id;
    }

    // Comprar: só clientes.
    public function create(User $user): bool
    {
        return $user->isClient();
    }

    // Usar a subscrição numa marcação (F5): só o titular, e só se for cliente.
    // O barbeiro nunca usa subscrições de clientes.
    public function book(User $user, Subscription $subscription): bool
    {
        return $user->isClient() && $user->id === $subscription->user_id;
    }

    // Suspender/reativar: só admin.
    public function update(User $user, Subscription $subscription): bool
    {
        return false;
    }

    public function delete(User $user, Subscription $subscription): bool
    {
        return false;
    }
}
