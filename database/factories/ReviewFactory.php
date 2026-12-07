<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    /**
     * Por omissão, a avaliação é sobre um Service (ver aboutBarber() para
     * gerar uma avaliação ao barbeiro em vez disso).
     */
    public function definition(): array
    {
        $service = Service::factory()->create();

        return [
            'reviewer_id' => User::factory()->client(),
            'appointment_id' => Appointment::factory(),
            'reviewable_type' => $service->getMorphClass(),
            'reviewable_id' => $service->id,
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional()->sentence(),
        ];
    }

    /**
     * Avaliação ao serviço (comportamento por omissão, aqui de forma explícita).
     */
    public function aboutService(): static
    {
        return $this->state(function (array $attributes) {
            $service = Service::factory()->create();

            return [
                'reviewable_type' => $service->getMorphClass(),
                'reviewable_id' => $service->id,
            ];
        });
    }

    /**
     * Avaliação ao barbeiro, em vez de ao serviço.
     */
    public function aboutBarber(): static
    {
        return $this->state(function (array $attributes) {
            $barber = User::factory()->barber()->create();

            return [
                'reviewable_type' => $barber->getMorphClass(),
                'reviewable_id' => $barber->id,
            ];
        });
    }

    public function positiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'rating' => fake()->numberBetween(4, 5),
        ]);
    }

    public function negativa(): static
    {
        return $this->state(fn (array $attributes) => [
            'rating' => fake()->numberBetween(1, 2),
        ]);
    }
}
