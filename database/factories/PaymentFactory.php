<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            // O pagador é sempre o cliente da marcação a que este pagamento pertence
            // (a 'appointment_id' já foi criada e resolvida quando este closure corre).
            'payer_id' => function (array $attributes) {
                $customerId = Appointment::find($attributes['appointment_id'])?->customer_id;

                return $customerId ?? User::factory()->client()->create()->id;
            },
            'amount' => fake()->randomFloat(2, 10, 100),
            'method' => fake()->randomElement(PaymentMethod::cases())->value,
            'status' => PaymentStatus::Pending->value,
            'paid_at' => null,
            'stripe_session_id' => null,
        ];
    }

    public function pendente(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Pending->value,
            'paid_at' => null,
        ]);
    }

    public function paga(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Paid->value,
            'paid_at' => now(),
        ]);
    }

    public function falhada(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed->value,
            'paid_at' => null,
        ]);
    }

    public function reembolsada(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Refunded->value,
            'paid_at' => now(),
        ]);
    }
}
