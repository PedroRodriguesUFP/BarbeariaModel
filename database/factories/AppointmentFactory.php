<?php

namespace Database\Factories;

use App\Enums\Status;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        return [
            'date' => fake()->dateTimeBetween('-1 month', '+1 month')->format('Y-m-d'),
            'time' => fake()->time('H:i:s'),
            'status' => Status::Pending->value,
            'customer_id' => User::factory()->client(),
            'service_id' => Service::factory(),
            'barber_id' => User::factory()->barber(),
        ];
    }

    public function pendente(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Pending->value,
        ]);
    }

    public function confirmada(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Confirmed->value,
        ]);
    }

    public function concluida(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Completed->value,
        ]);
    }

    public function cancelada(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Cancelled->value,
        ]);
    }

    /**
     * Marcação de um cliente sem conta (walk-in): sem customer_id.
     */
    public function walkIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'customer_id' => null,
            'walk_in_name' => fake()->name(),
            'walk_in_phone' => fake()->numerify('9########'),
        ]);
    }
}
