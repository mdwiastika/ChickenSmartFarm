<?php

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\User;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->coop = Coop::factory()->for($this->owner)->create(['node_id' => 'esp32_001122334455']);
    $this->settings = [
        'servo_open_deg' => 85,
        'servo_closed_deg' => 0,
        'close_lead_grams' => 5,
        'tolerance_grams' => 5,
        'max_open_seconds' => 30,
    ];
});

function receiveDeviceSettingsMessage(Coop $coop, string $topic, array $payload): void
{
    app(FeedingMqtt::class)->receive([
        'topic' => "smartfarm/devices/{$coop->node_id}/{$topic}",
        'qos' => 1,
        'payload' => json_encode(['device_id' => $coop->node_id] + $payload, JSON_THROW_ON_ERROR),
    ]);
}

test('compensation ranges require device support and are confirmed by the full settings report', function () {
    config(['iot.enabled' => false]);
    $url = route('coops.device-settings', $this->coop);
    $report = ['sampled_at' => now()->getTimestamp(), 'settings_revision' => 0];
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', $report + ['settings' => $this->settings]);
    $ranges = [
        ['min_grams' => 1000, 'lead_grams' => 17],
        ['min_grams' => 2501, 'lead_grams' => 21],
        ['min_grams' => 3500, 'lead_grams' => 25],
        ['min_grams' => 5000, 'lead_grams' => 25],
    ];
    $requested = $this->settings + ['close_lead_ranges' => $ranges];
    $this->actingAs($this->owner)->post($url, $requested)->assertSessionHasErrors('settings');

    $this->travel(1)->seconds();
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings_revision' => 0,
        'settings' => $this->settings + ['close_lead_ranges' => []],
    ]);
    $this->get(route('coops.index'))->assertInertia(fn (Assert $page) => $page
        ->where('coops.data.0.supports_close_lead_ranges', true)
        ->where('coops.data.0.device_settings', $this->settings));

    $this->post($url, $this->settings + ['close_lead_ranges' => array_map(fn (array $row) => array_map(strval(...), $row), $ranges)])
        ->assertSessionHasNoErrors();
    $command = FeedCommand::sole();
    expect($command->parameters['settings'])->toEqual($requested)
        ->and($command->parameters['settings']['close_lead_ranges'][0]['lead_grams'])->toBe(17)
        ->and($this->coop->fresh()->device_settings['values'])->toBe($this->settings);

    $ack = ['command_id' => $command->id, 'status' => 'completed', 'reason' => 'settings_saved', 'settings_revision' => $command->id];
    receiveDeviceSettingsMessage($this->coop, 'ack', $ack + ['settings' => $this->settings]);
    expect($command->fresh()->status)->toBe('queued');
    receiveDeviceSettingsMessage($this->coop, 'ack', $ack + ['settings' => $requested]);
    expect($command->fresh()->status)->toBe('completed')
        ->and($this->coop->fresh()->device_settings['values'])->toEqual($requested);

    $this->post($url, $this->settings)->assertSessionHasErrors('settings');
    $this->post($url, $this->settings + ['close_lead_ranges' => []])->assertSessionHasNoErrors();
    $fixed = FeedCommand::latest('id')->firstOrFail();
    expect($fixed->parameters['settings'])->toBe($this->settings);
    $fixed->update(['status' => 'sent']);
    $this->travel(1)->seconds();
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings_revision' => $fixed->id,
        'settings' => $this->settings + ['close_lead_ranges' => []],
    ]);
    expect($fixed->fresh()->status)->toBe('completed')
        ->and($this->coop->fresh()->device_settings['values'])->toBe($this->settings);
});

test('invalid compensation ranges cannot be queued or reported', function (array $ranges, string $error) {
    $settings = $this->settings + ['close_lead_ranges' => $ranges];
    $this->actingAs($this->owner)->post(route('coops.device-settings', $this->coop), $settings)->assertSessionHasErrors($error);
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(), 'settings_revision' => 0, 'settings' => $settings,
    ]);

    expect($this->coop->fresh()->device_settings)->toBeNull();
    $this->assertDatabaseCount('feed_commands', 0);
})->with([
    'duplicate' => [array_fill(0, 2, ['min_grams' => 1000, 'lead_grams' => 17]), 'close_lead_ranges.1.min_grams'],
    'out of order' => [[['min_grams' => 5000, 'lead_grams' => 25], ['min_grams' => 1000, 'lead_grams' => 17]], 'close_lead_ranges.1.min_grams'],
    'above the rated load' => [[['min_grams' => 10001, 'lead_grams' => 17]], 'close_lead_ranges.0.min_grams'],
    'above 30 grams' => [[['min_grams' => 5000, 'lead_grams' => 31]], 'close_lead_ranges.0.lead_grams'],
    'missing compensation' => [[['min_grams' => 5000]], 'close_lead_ranges.0.lead_grams'],
    'too many ranges' => [array_fill(0, 9, ['min_grams' => 1000, 'lead_grams' => 17]), 'close_lead_ranges'],
]);

test('the owner can only queue valid settings for an idle device with a recent settings report', function () {
    config(['iot.enabled' => false]);
    $url = route('coops.device-settings', $this->coop);
    $this->actingAs($this->owner)->post($url, $this->settings)->assertSessionHasErrors('settings');

    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings' => $this->settings,
        'settings_revision' => 0,
    ]);

    $this->post($url, array_replace($this->settings, ['servo_open_deg' => 5, 'servo_closed_deg' => 4]))
        ->assertSessionHasErrors('servo_open_deg');
    $this->post($url, array_replace($this->settings, ['servo_closed_deg' => 5]))
        ->assertSessionHasErrors('hopper_empty');
    $this->actingAs(User::factory()->create())->post($url, $this->settings)->assertNotFound();

    $requested = array_replace($this->settings, ['servo_open_deg' => 90, 'servo_closed_deg' => 5]);
    $this->actingAs($this->owner)->post($url, $requested + ['hopper_empty' => true])->assertSessionHasNoErrors();
    $this->post($url, $this->settings)->assertSessionHasErrors('settings');

    $command = FeedCommand::sole();
    expect($command->operation)->toBe(FeedCommand::SETTINGS)
        ->and($command->parameters)->toBe(['settings' => $requested, 'hopper_empty' => true])
        ->and($this->coop->fresh()->device_settings['values'])->toBe($this->settings);
    $this->get(route('coops.index'))->assertInertia(fn (Assert $page) => $page
        ->where('coops.data.0.device_settings', $this->settings)
        ->where('coops.data.0.device_settings_online', true)
        ->where('coops.data.0.latest_settings_command.display_status', 'queued')
        ->where('coops.data.0.latest_command', null)
    );
});

test('a settings ACK confirms the exact settings while older heartbeats cannot roll them back', function () {
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings' => $this->settings,
        'settings_revision' => 0,
    ]);
    $requested = array_replace($this->settings, ['servo_open_deg' => 90]);
    $command = app(FeedingSchedule::class)->configureDevice($this->coop, $requested, false, CarbonImmutable::now('UTC'));
    $response = [
        'command_id' => $command->id,
        'status' => 'completed',
        'reason' => 'settings_saved',
        'settings_revision' => $command->id,
    ];

    receiveDeviceSettingsMessage($this->coop, 'ack', $response + ['settings' => $this->settings]);
    expect($command->fresh()->status)->toBe('queued');

    receiveDeviceSettingsMessage($this->coop, 'ack', $response + ['settings' => $requested]);
    receiveDeviceSettingsMessage($this->coop, 'ack', $response + ['settings' => $requested]);
    $this->travel(1)->seconds();
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings' => $this->settings,
        'settings_revision' => 0,
    ]);

    expect($command->fresh()->status)->toBe('completed')
        ->and($command->fresh()->result['settings'])->toBe($requested)
        ->and($this->coop->fresh()->device_settings['values'])->toBe($requested);
    $this->assertDatabaseCount('feeding_logs', 0);
    $this->assertDatabaseCount('actuation_logs', 0);
    $this->assertDatabaseHas('mqtt_messages', ['status' => 'duplicate']);
});

test('the listener claims a queued settings command once', function () {
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings' => $this->settings,
        'settings_revision' => 0,
    ]);
    $command = app(FeedingSchedule::class)->configureDevice($this->coop, $this->settings, false, CarbonImmutable::now('UTC'));
    $mqtt = $this->partialMock(FeedingMqtt::class, function ($mock) use ($command) {
        $mock->shouldReceive('send')->once()->withArgs(fn (FeedCommand $row) => $row->is($command))->andReturnTrue();
    });

    $mqtt->dispatchDeviceCommands();
    $mqtt->dispatchDeviceCommands();

    expect($command->fresh()->status)->toBe('dispatching');
});

test('a heartbeat can complete an unconfirmed settings command without an ACK', function () {
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', [
        'sampled_at' => now()->getTimestamp(),
        'settings' => $this->settings,
        'settings_revision' => 0,
    ]);
    $requested = array_replace($this->settings, ['servo_open_deg' => 90]);
    $command = app(FeedingSchedule::class)->configureDevice($this->coop, $requested, false, CarbonImmutable::now('UTC'));
    $command->update(['status' => 'unconfirmed']);

    $this->travel(1)->seconds();
    $heartbeat = ['sampled_at' => now()->getTimestamp(), 'settings_revision' => $command->id];
    receiveDeviceSettingsMessage($this->coop, 'heartbeat', $heartbeat + ['settings' => $this->settings]);
    expect($command->fresh()->status)->toBe('unconfirmed')
        ->and($this->coop->fresh()->device_settings['revision'])->toBe(0);

    receiveDeviceSettingsMessage($this->coop, 'heartbeat', $heartbeat + ['settings' => $requested]);
    expect($command->fresh()->status)->toBe('completed')
        ->and($command->fresh()->result['confirmed_via'])->toBe('heartbeat')
        ->and($this->coop->fresh()->device_settings['values'])->toBe($requested);
    $this->assertDatabaseCount('feeding_logs', 0);
    $this->assertDatabaseCount('actuation_logs', 0);
});
