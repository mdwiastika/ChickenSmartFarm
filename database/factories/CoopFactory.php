<?php

namespace Database\Factories;

use App\Models\Coop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coop>
 */
class CoopFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'node_id' => strtoupper(implode(':', array_map(fn () => fake()->hexColor() ? substr(md5(fake()->unique()->uuid()), 0, 2) : '00', range(1, 6)))),
            'user_id' => User::factory(),
            'coop_name' => 'Kandang '.fake()->randomElement(['A', 'B', 'C', 'D']).fake()->numberBetween(1, 9),
            'population' => fake()->numberBetween(500, 2000),
            'start_date' => fake()->dateTimeBetween('-90 days', 'now'),
        ];
    }
}
