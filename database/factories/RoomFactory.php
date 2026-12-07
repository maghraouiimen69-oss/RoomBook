<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Room>
 */
class RoomFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $equipments = ['projector', 'whiteboard', 'video conferencing', 'air conditioning', 'speakers', 'TV'];
        $names = ['Conference Room', 'Computer Lab', 'Meeting Room', 'Study Room', 'Training Room', 'Seminar Room'];

        return [
            'name' => fake()->randomElement($names) . ' ' . fake()->unique()->numberBetween(1, 999),
            'capacity' => fake()->numberBetween(4, 60),
            'location' => 'Building ' . fake()->randomElement(['A', 'B', 'C', 'D']) . ', Floor ' . fake()->numberBetween(0, 5),
            // Pick a random subset of equipment (or null sometimes)
            'equipment' => fake()->boolean(80) ? fake()->randomElements($equipments, fake()->numberBetween(1, 3)) : null,
            'is_active' => fake()->boolean(90), // most rooms active
        ];
    }

    /** State: guaranteed active room. */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => true]);
    }

    /** State: inactive room. */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
