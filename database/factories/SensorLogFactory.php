<?php

namespace Database\Factories;

use App\Models\Coop;
use App\Models\SensorLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SensorLog>
 */
class SensorLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $temperature = fake()->randomFloat(1, 25.0, 35.0);
        $humidity = fake()->randomFloat(1, 50.0, 85.0);

        return [
            'coop_id' => Coop::factory(),
            'temperature' => $temperature,
            'humidity' => $humidity,
            'thi_value' => round($temperature - (0.55 - 0.0055 * $humidity) * ($temperature - 14.5), 2),
            'feed_weight_actual' => fake()->randomFloat(1, 100.0, 500.0),
        ];
    }
}
