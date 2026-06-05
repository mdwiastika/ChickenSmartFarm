<?php

namespace Database\Factories;

use App\Models\Coop;
use App\Models\DeviceStatusLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceStatusLog>
 */
class DeviceStatusLogFactory extends Factory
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
            'node_id' => strtoupper(implode(':', array_map(fn () => substr(md5(fake()->unique()->uuid()), 0, 2), range(1, 6)))),
            'connection_status' => fake()->randomElement(['online', 'offline']),
            'power_status' => fake()->randomElement(['normal', 'low_battery', 'charging']),
            'last_seen' => fake()->dateTimeBetween('-1 hour', 'now'),
        ];
    }

    /**
     * Indicate the device is online with normal power.
     */
    public function online(): static
    {
        return $this->state(fn (array $attributes) => [
            'connection_status' => 'online',
            'power_status' => 'normal',
            'last_seen' => now(),
        ]);
    }
}
