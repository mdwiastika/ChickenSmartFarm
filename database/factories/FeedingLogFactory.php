<?php

namespace Database\Factories;

use App\Models\Coop;
use App\Models\FeedingLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedingLog>
 */
class FeedingLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $targetFeed = fake()->randomFloat(1, 100.0, 400.0);
        $actualFeed = round($targetFeed * fake()->randomFloat(2, 0.75, 1.0), 1);
        $feedWaste = round($targetFeed - $actualFeed, 1);

        return [
            'coop_id' => Coop::factory(),
            'target_feed' => $targetFeed,
            'actual_feed' => $actualFeed,
            'feed_waste' => $feedWaste,
            'status' => fake()->randomElement(['Completed', 'Partial', 'Gagal']),
            'timestamp' => fake()->dateTimeBetween('-30 days', 'now'),
        ];
    }

    /**
     * Indicate a completed feeding session with no waste.
     */
    public function completed(): static
    {
        return $this->state(function (array $attributes) {
            $targetFeed = $attributes['target_feed'];

            return [
                'actual_feed' => $targetFeed,
                'feed_waste' => 0.0,
                'status' => 'Completed',
            ];
        });
    }
}
