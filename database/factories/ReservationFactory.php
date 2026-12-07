<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     * NOTE: random start/end may overlap; the seeder builds non-overlapping data explicitly.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 day', '+10 days');
        $end = (clone $start)->modify('+' . fake()->numberBetween(1, 3) . ' hours');

        return [
            'room_id' => Room::factory(),
            'user_id' => User::factory(),
            'start_at' => $start,
            'end_at' => $end,
            'purpose' => fake()->sentence(4),
            'status' => fake()->randomElement([ReservationStatus::Pending, ReservationStatus::Confirmed]),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ReservationStatus::Confirmed]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ReservationStatus::Cancelled]);
    }
}
