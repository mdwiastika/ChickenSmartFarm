<?php

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\MqttMessage;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['iot.enabled' => true]);
    $this->coop = Coop::factory()->create(['node_id' => 'esp32_001122334455', 'start_date' => '2026-12-16', 'population' => 25]);
    DB::table('coop_feeding_schedules')->insert(['coop_id' => $this->coop->node_id, 'feed_time' => '12:00']);
    $this->slot = CarbonImmutable::parse('2026-12-24 12:00', 'Asia/Jakarta')->utc();
    $this->mqtt = app(FeedingMqtt::class);
    $this->schedule = app(FeedingSchedule::class);
});

function latencyTelemetry(Coop $coop, CarbonImmutable $sampledAt, int $sequence, ?int $sampleUptime = null): array
{
    return [
        'topic' => "smartfarm/devices/{$coop->node_id}/telemetry",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $coop->node_id, 'boot_id' => '1234abcd', 'seq' => $sequence,
            'sampled_at' => $sampledAt->getTimestamp(), 'sampled_at_ms' => (int) $sampledAt->valueOf(),
            'suhu' => 30, 'rh' => 70, 'berat_gram' => 2000,
        ] + ($sampleUptime === null ? [] : ['sampled_uptime_ms' => $sampleUptime]), JSON_THROW_ON_ERROR),
    ];
}

test('a new telemetry sample triggers the due session exactly once, while pre-slot readings do not', function () {
    $before = $this->slot->subSeconds(2);
    $this->travelTo($before);
    $sample = $this->mqtt->receive(latencyTelemetry($this->coop, $before, 1));
    expect($this->schedule->prepareFromTelemetry($sample, $before))->toBeNull();
    $this->travelTo($this->slot);
    $this->schedule->prepare($this->slot);
    expect($this->schedule->prepareFromTelemetry($sample, $this->slot))->toBeNull();
    $this->assertDatabaseCount('feed_commands', 0);

    $sampled = $this->slot->addMilliseconds(200);
    $received = $sampled->addMilliseconds(50);
    $this->travelTo($received);
    $message = latencyTelemetry($this->coop, $sampled, 2);
    $sample = $this->mqtt->receive($message, $received);
    $command = $this->schedule->prepareFromTelemetry($sample, $received);
    expect($command->timing['trigger'])->toBe('telemetry')
        ->and($command->prediction['sampled_at_ms'])->toBe((int) $sampled->valueOf())
        ->and($command->timing['telemetry_received_at_ms'])->toBe((int) $received->valueOf())
        ->and($command->timing['inference_started_at_ms'])->toBe((int) $received->valueOf())
        ->and($this->mqtt->receive($message))->toBeNull();
    expect(MqttMessage::where('status', 'received')->latest('id')->first()->received_at_ms)->toBe((int) $received->valueOf());

    $later = $received->addSeconds(5);
    $this->travelTo($later);
    $anotherSample = $this->mqtt->receive(latencyTelemetry($this->coop, $later, 3));
    expect($this->schedule->prepareFromTelemetry($anotherSample, $later))->toBeNull();
    $this->schedule->prepare($later->addMinute());
    $this->assertDatabaseCount('sensor_logs', 3);
    $this->assertDatabaseCount('feed_commands', 1);
    $this->assertDatabaseCount('daily_feed_targets', 1);

    $command->update(['result' => ['actuated_at_ms' => (int) $sampled->addMilliseconds(210)->valueOf()]]);
    expect(Artisan::call('iot:latency', ['device_id' => $this->coop->node_id]))->toBe(0);
    $lines = explode("\n", trim(Artisan::output()));
    $row = array_combine(str_getcsv($lines[0], ',', '"', ''), str_getcsv($lines[1], ',', '"', ''));
    expect($row['end_to_end_ms'])->toBe('210')
        ->and($row['end_to_end_basis'])->toBe('wall_clock');
});

test('end-to-end latency uses the device uptime only when actuation and telemetry share a boot', function (string $actuatedBootId, int $actuatedUptime, string $expectedLatency, string $expectedBasis) {
    $sampled = $this->slot->addMilliseconds(200);
    $received = $sampled->addMilliseconds(50);
    $this->travelTo($received);

    $sample = $this->mqtt->receive(latencyTelemetry($this->coop, $sampled, 1, 1234567), $received);
    expect($sample->sampled_uptime_ms)->toBe(1234567);

    $command = $this->schedule->prepareFromTelemetry($sample, $received);
    expect($command->prediction['sampled_uptime_ms'])->toBe(1234567);

    $this->mqtt->receive([
        'topic' => "smartfarm/devices/{$this->coop->node_id}/ack",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $this->coop->node_id,
            'command_id' => $command->id,
            'status' => 'completed',
            'start_grams' => 2000,
            'end_grams' => 2000 - $command->target_grams,
            'actuated_at_ms' => (int) $sampled->subMilliseconds(40)->valueOf(),
            'actuated_uptime_ms' => $actuatedUptime,
            'actuated_boot_id' => $actuatedBootId,
        ], JSON_THROW_ON_ERROR),
    ]);

    expect($command->fresh()->result['actuated_uptime_ms'])->toBe($actuatedUptime)
        ->and($command->fresh()->result['actuated_boot_id'])->toBe($actuatedBootId);

    expect(Artisan::call('iot:latency', ['device_id' => $this->coop->node_id]))->toBe(0);
    $lines = explode("\n", trim(Artisan::output()));
    $row = array_combine(str_getcsv($lines[0], ',', '"', ''), str_getcsv($lines[1], ',', '"', ''));

    expect($row['end_to_end_ms'])->toBe($expectedLatency)
        ->and($row['end_to_end_basis'])->toBe($expectedBasis);
})->with([
    'same boot despite wall clock correction' => ['1234abcd', 1234777, '210', 'monotonic'],
    'different boot' => ['deadbeef', 1234777, '', ''],
    'uptime before the sample' => ['1234abcd', 1234500, '', ''],
]);

test('scheduler recovers a missed live trigger after the scheduled minute', function () {
    $received = $this->slot->addSeconds(5);
    $this->travelTo($received);
    $this->mqtt->receive(latencyTelemetry($this->coop, $received, 1));
    $this->schedule->prepare($received);
    $this->assertDatabaseCount('feed_commands', 0);

    $fallback = $this->slot->addMinute();
    $this->travelTo($fallback);
    $this->schedule->prepare($fallback);
    $this->schedule->prepare($fallback);
    expect(FeedCommand::sole()->timing['trigger'])->toBe('scheduler');
    $this->assertDatabaseCount('feed_commands', 1);
});

test('stale telemetry and disabled IoT do not trigger a feed but are saved', function () {
    $now = $this->slot->addSeconds(20);
    $this->travelTo($now);
    $sample = $this->mqtt->receive(latencyTelemetry($this->coop, $this->slot, 1));
    expect($this->schedule->prepareFromTelemetry($sample, $now))->toBeNull();
    config(['iot.enabled' => false]);
    expect($this->mqtt->receive(latencyTelemetry($this->coop, $now, 2)))->toBeNull();
    $this->assertDatabaseCount('feed_commands', 0);
    $this->assertDatabaseCount('sensor_logs', 2);
});

test('a feed claim cannot publish the same queued command concurrently', function () {
    config(['iot.mqtt_client_config' => null]);
    $this->travelTo($this->slot);
    $command = $this->schedule->manual($this->coop->node_id, 120, $this->slot);
    $staleCopy = $command->fresh();
    $command->update(['status' => 'accepted']);
    expect($this->mqtt->send($staleCopy))->toBeFalse();
    expect($command->fresh()->status)->toBe('accepted');
});
