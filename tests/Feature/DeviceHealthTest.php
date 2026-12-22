<?php

use App\Models\Coop;
use App\Models\DeviceStatusLog;
use App\Models\User;
use App\Services\FeedingMqtt;
use Inertia\Testing\AssertableInertia as Assert;

function receiveDeviceHealthHeartbeat(Coop $coop, array $payload = []): void
{
    app(FeedingMqtt::class)->receive([
        'topic' => "smartfarm/devices/{$coop->node_id}/heartbeat",
        'qos' => 1,
        'payload' => json_encode([
            'device_id' => $coop->node_id,
            'sampled_at' => now()->getTimestamp(),
        ] + $payload, JSON_THROW_ON_ERROR),
    ]);
}

test('a component health heartbeat is shown for its coop until it is stale', function () {
    $owner = User::factory()->create();
    $coop = Coop::factory()->for($owner)->create(['node_id' => 'esp32_001122334455']);
    $health = ['sht31' => 'ok', 'load_cell' => 'unstable', 'servo_pwm' => 'active'];
    $this->travelTo(now()->startOfSecond());
    receiveDeviceHealthHeartbeat($coop, ['health' => $health]);

    expect(DeviceStatusLog::sole()->component_health)->toBe($health);
    $this->actingAs($owner)->get(route('dashboard', ['coop' => $coop->node_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('deviceStatus.connection_status', 'online')
            ->where('deviceStatus.components', $health));

    $this->travel(121)->seconds();
    $this->get(route('dashboard', ['coop' => $coop->node_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('deviceStatus.connection_status', 'offline')
            ->where('deviceStatus.components', null));
});

test('legacy firmware remains online without showing previous component health', function () {
    $owner = User::factory()->create();
    $coop = Coop::factory()->for($owner)->create(['node_id' => 'esp32_001122334455']);
    $otherCoop = Coop::factory()->create(['node_id' => 'esp32_001122334456']);
    $health = ['sht31' => 'ok', 'load_cell' => 'ok', 'servo_pwm' => 'active'];
    receiveDeviceHealthHeartbeat($coop, ['health' => $health]);
    receiveDeviceHealthHeartbeat($otherCoop, ['health' => $health]);
    $this->travel(1)->seconds();
    receiveDeviceHealthHeartbeat($coop);

    $this->actingAs($owner)->get(route('dashboard', ['coop' => $otherCoop->node_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedCoop', $coop->node_id)
            ->where('deviceStatus.connection_status', 'online')
            ->where('deviceStatus.components', null));
});

test('a heartbeat rejects malformed component health', function (array $health) {
    $coop = Coop::factory()->create(['node_id' => 'esp32_001122334455']);
    receiveDeviceHealthHeartbeat($coop, ['health' => $health]);

    $this->assertDatabaseCount('device_status_logs', 0);
    $this->assertDatabaseHas('mqtt_messages', ['status' => 'invalid']);
})->with([
    'missing key' => [['sht31' => 'ok', 'servo_pwm' => 'active']],
    'invalid state' => [['sht31' => 'ok', 'load_cell' => 'ok', 'servo_pwm' => 'moving']],
    'extra key' => [['sht31' => 'ok', 'load_cell' => 'ok', 'servo_pwm' => 'active', 'servo_power' => 'on']],
]);
