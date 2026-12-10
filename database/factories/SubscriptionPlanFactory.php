<?php

namespace Database\Factories;

use App\Enums\BillingPeriod;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    protected $model = SubscriptionPlan::class;

    public function definition(): array
    {
        return [
            'name'                => 'Plano ' . fake()->unique()->word(),
            'description'         => fake()->sentence(),
            'monthly_price'       => 25.00,
            'cuts_per_month'      => 2,
            'billing_period'      => BillingPeriod::Monthly->value,
            'booking_window_days' => 15,
            'allows_bulk_booking' => true,
            'active'              => true,
        ];
    }

    public function mensal(): static
    {
        return $this->state(fn () => [
            'billing_period' => BillingPeriod::Monthly->value,
            'monthly_price'  => 25.00,
        ]);
    }

    public function anual(): static
    {
        return $this->state(fn () => [
            'billing_period' => BillingPeriod::Yearly->value,
            'monthly_price'  => 250.00,
        ]);
    }

    public function semBloco(): static
    {
        return $this->state(fn () => ['allows_bulk_booking' => false]);
    }

    public function inativo(): static
    {
        return $this->state(fn () => ['active' => false]);
    }
}
