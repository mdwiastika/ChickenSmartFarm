<?php

namespace Database\Factories;

use App\Models\Coop;
use App\Models\DailyPerformance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPerformance>
 */
class DailyPerformanceFactory extends Factory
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
            'date' => fake()->dateTimeBetween('-30 days', 'now'),
            'total_feed' => fake()->randomFloat(1, 500.0, 3000.0),
            'average_weight' => fake()->randomFloat(2, 0.3, 3.5),
            'fcr' => fake()->randomFloat(2, 1.2, 2.5),
            'mortality' => fake()->randomFloat(2, 0.0, 5.0),
        ];
    }
}
