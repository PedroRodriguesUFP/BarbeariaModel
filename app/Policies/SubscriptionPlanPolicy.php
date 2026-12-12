<?php

namespace App\Policies;

use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * Planos de subscrição. Qualquer utilizador vê os planos ativos (página
 * pública de planos); gerir é só do admin (Gate::before).
 */
class SubscriptionPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, SubscriptionPlan $plan): bool
    {
        return $plan->active;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SubscriptionPlan $plan): bool
    {
        return false;
    }

    // Planos com subscrições nunca se apagam (RESTRICT): o controller também o verifica.
    public function delete(User $user, SubscriptionPlan $plan): bool
    {
        return false;
    }
}
