<?php

namespace Database\Factories;

use App\Models\MqttMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MqttMessage>
 */
class MqttMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $topic = fake()->randomElement([
            'farm/coop/sensor',
            'farm/coop/actuator',
            'farm/coop/status',
            'farm/coop/feed',
            'farm/coop/alert',
        ]);

        return [
            'topic' => $topic,
            'payload' => json_encode([
                'node_id' => strtoupper(implode(':', array_map(fn () => substr(md5(fake()->unique()->uuid()), 0, 2), range(1, 6)))),
                'value' => fake()->randomFloat(2, 0, 100),
            ]),
            'qos' => fake()->randomElement([0, 1, 2]),
            'status' => fake()->randomElement(['received', 'processed', 'failed']),
            'received_at' => fake()->dateTimeBetween('-1 day', 'now'),
        ];
    }
}
