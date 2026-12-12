<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'user_id'              => User::factory()->client(),
            'subscription_plan_id' => SubscriptionPlan::factory(),
            'status'               => SubscriptionStatus::Active->value,
            'start_date'           => today()->toDateString(),
            'end_date'             => today()->addMonthNoOverflow()->subDay()->toDateString(),
            'cancelled_at'         => null,
        ];
    }

    public function pendente(): static
    {
        return $this->state(fn () => ['status' => SubscriptionStatus::PendingPayment->value]);
    }

    public function suspensa(): static
    {
        return $this->state(fn () => ['status' => SubscriptionStatus::Suspended->value]);
    }

    public function cancelada(): static
    {
        return $this->state(fn () => [
            'status'       => SubscriptionStatus::Cancelled->value,
            'cancelled_at' => now(),
        ]);
    }

    public function expirada(): static
    {
        return $this->state(fn () => [
            'status'     => SubscriptionStatus::Expired->value,
            'start_date' => today()->subMonths(2)->toDateString(),
            'end_date'   => today()->subMonth()->subDay()->toDateString(),
        ]);
    }

    public function anual(): static
    {
        return $this->state(fn () => [
            'subscription_plan_id' => SubscriptionPlan::factory()->anual(),
            'end_date'             => today()->addYearNoOverflow()->subDay()->toDateString(),
        ]);
    }
}
