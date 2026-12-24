<?php

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\User;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('the owner can tare an empty hopper with feeding disabled', function () {
    config(['iot.enabled' => false]);
    $owner = User::factory()->create();
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455', 'user_id' => $owner->id]);
    $url = route('coops.tare', $coop);

    $this->actingAs($owner)->post($url, ['hopper_empty' => false])->assertSessionHasErrors('hopper_empty');
    $this->post($url, ['hopper_empty' => true])->assertSessionHasNoErrors();
    $this->post($url, ['hopper_empty' => true])->assertSessionHasErrors('hopper_empty');
    $this->actingAs(User::factory()->create())->post($url, ['hopper_empty' => true])->assertNotFound();
    $this->assertDatabaseCount('feed_commands', 1);
    $this->assertDatabaseHas('feed_commands', ['coop_id' => $coop->node_id, 'operation' => FeedCommand::TARE, 'status' => 'queued']);
});

test('tare completion records the device response without a feeding or actuation log', function () {
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    $command = app(FeedingSchedule::class)->tare($coop, CarbonImmutable::now('UTC'));
    $message = [
        'topic' => "smartfarm/devices/{$coop->node_id}/ack",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $coop->node_id,
            'command_id' => $command->id,
            'status' => 'completed',
            'reason' => 'tare_complete',
        ], JSON_THROW_ON_ERROR),
    ];

    app(FeedingMqtt::class)->receive($message);
    app(FeedingMqtt::class)->receive($message);

    expect($command->fresh()->result['reason'])->toBe('tare_complete')
        ->and($command->fresh()->status)->toBe('completed');
    $this->assertDatabaseCount('feeding_logs', 0);
    $this->assertDatabaseCount('actuation_logs', 0);
    $this->assertDatabaseHas('mqtt_messages', ['status' => 'duplicate']);
});

test('the listener claims a tare once and leaves expired or feeding commands untouched', function () {
    $now = CarbonImmutable::now('UTC');
    $this->travelTo($now);
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    $schedule = app(FeedingSchedule::class);
    $expired = $schedule->tare($coop, $now->subMinute());
    $tare = $schedule->tare($coop, $now);
    $otherCoop = Coop::factory()->create(['node_id' => 'esp32_001122334456']);
    $feed = $schedule->manual($otherCoop->node_id, 120, $now);
    $mqtt = $this->partialMock(FeedingMqtt::class, function ($mock) use ($tare) {
        $mock->shouldReceive('send')->once()->withArgs(fn (FeedCommand $command) => $command->is($tare))->andReturnTrue();
    });

    $mqtt->dispatchDeviceCommands();
    $mqtt->dispatchDeviceCommands();

    expect($tare->fresh()->status)->toBe('dispatching')
        ->and($expired->fresh()->status)->toBe('queued')
        ->and($feed->fresh()->status)->toBe('queued');
});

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
    config(['iot.enabled' => true]);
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
    $sample = $mqtt->receive($message);
    $command = $schedule->prepareFromTelemetry($sample, $morning);
    expect($mqtt->receive($message))->toBeNull();
    $this->assertDatabaseCount('sensor_logs', 1);
    $schedule->prepare($morning);
    $schedule->prepare($morning);
    $this->assertDatabaseCount('feed_commands', 1);
    expect($command->timing['trigger'])->toBe('telemetry')
        ->and($command->timing['telemetry_received_at_ms'])->toBe((int) $morning->valueOf());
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
    $sample = $mqtt->receive($message);
    $schedule->prepareFromTelemetry($sample, $evening);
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

test('the manual command confirms broker delivery separately from the feeding result', function () {
    config(['iot.enabled' => true]);
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    $this->mock(FeedingMqtt::class, function ($mock) {
        $mock->shouldReceive('send')->once()->andReturnTrue();
    });

    $this->artisan('iot:feed', ['device_id' => $coop->node_id, 'grams' => '120'])
        ->expectsOutputToContain('diterima broker MQTT. Menunggu hasil ESP32.')
        ->assertSuccessful();
});

test('a higher ending weight is invalid while an unchanged weight can measure zero', function (float $end, ?float $actual) {
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    $command = app(FeedingSchedule::class)->manual($coop->node_id, 120, CarbonImmutable::now('UTC'));
    app(FeedingMqtt::class)->receive([
        'topic' => "smartfarm/devices/{$coop->node_id}/ack",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $coop->node_id, 'command_id' => $command->id,
            'status' => 'failed', 'reason' => 'outside_tolerance', 'start_grams' => 843.7, 'end_grams' => $end,
        ], JSON_THROW_ON_ERROR),
    ]);

    $result = $command->fresh()->result;
    $actualGrams = $result['actual_grams'] === null ? null : (float) $result['actual_grams'];
    expect($actualGrams)->toBe($actual)
        ->and($result['reason'])->toBe('outside_tolerance')
        ->and($result['measurement_error'] ?? null)->toBe($actual === null ? 'end_weight_above_start' : null);
    $this->assertDatabaseHas('feeding_logs', ['coop_id' => $coop->node_id, 'actual_feed' => $actual, 'status' => 'Gagal']);
})->with([
    'higher ending weight' => [850.0, null],
    'unchanged ending weight' => [843.7, 0.0],
]);
