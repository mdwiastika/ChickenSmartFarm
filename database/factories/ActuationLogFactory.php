<?php

namespace Database\Factories;

use App\Models\ActuationLog;
use App\Models\Coop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActuationLog>
 */
class ActuationLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coop_id' => Coop::factory(),
            'fuzzy_target_g' => fake()->randomFloat(1, 50.0, 500.0),
            'servo_status' => fake()->randomElement(['OPEN', 'CLOSED']),
        ];
    }
}
