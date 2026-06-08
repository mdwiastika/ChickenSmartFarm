<?php

namespace Database\Factories;

use App\Models\FuzzyRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FuzzyRule>
 */
class FuzzyRuleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'age_phase' => $this->faker->numberBetween(1, 6),
            'thi_level' => $this->faker->numberBetween(1, 4),
            'target_feed' => $this->faker->numberBetween(50, 200),
            'multiplier' => $this->faker->randomFloat(2, 0.8, 1.5),
            'description' => $this->faker->sentence(),
        ];
    }
}
