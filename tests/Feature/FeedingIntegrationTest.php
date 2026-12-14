<?php

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\User;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('a coop owner can save and clear unique feeding times', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $data = [
        'node_id' => 'esp32_001122334455',
        'coop_name' => 'Kandang Uji',
        'population' => 50,
        'start_date' => '2026-12-01',
    ];

    $this->post(route('coops.store'), $data + ['feeding_times' => ['06:00', '06:00']])
        ->assertSessionHasErrors(['feeding_times.0']);
    $this->post(route('coops.store'), $data + ['feeding_times' => ['06:00', '15:00']])
        ->assertRedirect(route('coops.index'));
    $this->assertDatabaseCount('coop_feeding_schedules', 2);
    $this->put(route('coops.update', $data['node_id']), $data + ['feeding_times' => []])
        ->assertRedirect(route('coops.index'));
    $this->assertDatabaseCount('coop_feeding_schedules', 0);
});

test('scheduled feeding recomputes each session and preserves its daily reference', function () {
    $coop = Coop::factory()->create([
        'node_id' => 'esp32_001122334455',
        'population' => 50,
        'start_date' => '2026-11-24',
    ]);
    $device = $coop->node_id;
    $mqtt = app(FeedingMqtt::class);
    $schedule = app(FeedingSchedule::class);
    foreach (['06:00', '12:00', '18:00'] as $time) {
        DB::table('coop_feeding_schedules')->insert(['coop_id' => $device, 'feed_time' => $time]);
    }

    $morning = CarbonImmutable::parse('2026-12-14 06:00', 'Asia/Jakarta')->utc();
    $this->travelTo($morning);
    $message = [
        'topic' => "smartfarm/devices/{$device}/telemetry",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $device, 'boot_id' => '1234abcd', 'seq' => 1,
            'sampled_at' => $morning->getTimestamp(), 'suhu' => 30, 'rh' => 70, 'berat_gram' => 2090,
        ], JSON_THROW_ON_ERROR),
    ];
    $mqtt->receive($message);
    $mqtt->receive($message);
    $this->assertDatabaseCount('sensor_logs', 1);
    $schedule->prepare($morning);
    $schedule->prepare($morning);
    $this->assertDatabaseCount('feed_commands', 1);
    $this->assertDatabaseHas('feed_commands', ['coop_id' => $device, 'target_grams' => 1595]);
    $this->assertDatabaseHas('daily_feed_targets', ['coop_id' => $device, 'age_days' => 21, 'grams_per_bird' => 95.7]);

    $evening = $morning->addHours(12);
    $this->travelTo($evening);
    $schedule->prepare($evening);
    $this->assertDatabaseCount('feed_commands', 1);
    $message['payload'] = json_encode([
        'device_id' => $device, 'boot_id' => '1234abcd', 'seq' => 2,
        'sampled_at' => $evening->getTimestamp(), 'suhu' => 27, 'rh' => 85, 'berat_gram' => null,
    ], JSON_THROW_ON_ERROR);
    $mqtt->receive($message);
    $schedule->prepare($evening);
    $this->assertDatabaseCount('feed_commands', 2);
    $this->assertDatabaseHas('feed_commands', ['coop_id' => $device, 'target_grams' => 1866.7]);
    $this->assertDatabaseCount('daily_feed_targets', 1);
});

test('the manual 120 gram command reconciles one feeding result even if the ACK repeats', function () {
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    $device = $coop->node_id;
    $command = app(FeedingSchedule::class)->manual($device, 120, CarbonImmutable::now('UTC'));
    $mqtt = app(FeedingMqtt::class);
    $accepted = ['device_id' => $device, 'command_id' => $command->id, 'status' => 'accepted'];
    $completed = array_replace($accepted, ['status' => 'completed', 'start_grams' => 2090, 'end_grams' => 1970]);

    foreach ([$accepted, $completed, $completed, $accepted] as $payload) {
        $mqtt->receive([
            'topic' => "smartfarm/devices/{$device}/ack", 'qos' => 1,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    expect(FeedCommand::findOrFail($command->id)->result['actual_grams'])->toEqual(120.0);
    $this->assertDatabaseCount('feeding_logs', 1);
    $this->assertDatabaseHas('feeding_logs', ['coop_id' => $device, 'actual_feed' => 0.12, 'feed_waste' => null]);
});
