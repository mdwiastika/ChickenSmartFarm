<?php

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\User;
use App\Services\FeederFirmware;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['iot.enabled' => true, 'iot.firmware_release' => 2, 'app.url' => 'https://farm.example.test']);
    $this->owner = User::factory()->create();
    $this->coop = Coop::factory()->for($this->owner)->create(['node_id' => 'esp32_001122334455']);
    $this->image = "\xe9".str_repeat("\x00", 31)."\x32\x54\xcd\xab".str_repeat('image', 100);
    Storage::fake('local')->put(FeederFirmware::path($this->coop->node_id, 2), $this->image);
});

function receiveFirmwareMessage(Coop $coop, string $topic, array $payload): void
{
    app(FeedingMqtt::class)->receive([
        'topic' => "smartfarm/devices/{$coop->node_id}/{$topic}",
        'qos' => 1,
        'payload' => json_encode(['device_id' => $coop->node_id] + $payload, JSON_THROW_ON_ERROR),
    ]);
}

test('only the owner can queue a configured firmware release for an online OTA device', function () {
    $url = route('coops.firmware', $this->coop);
    $this->actingAs(User::factory()->create())->post($url, ['version' => 2])->assertNotFound();
    $this->actingAs($this->owner)->post($url, ['version' => 2])->assertSessionHasErrors('version');

    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => now()->getTimestamp(), 'firmware_version' => 1]);
    $this->post($url, ['version' => 3])->assertSessionHasErrors('version');
    $this->post($url, ['version' => 2])->assertSessionHasNoErrors();
    $this->post($url, ['version' => 2])->assertSessionHasErrors('version');

    $command = FeedCommand::sole();
    expect($command->operation)->toBe(FeedCommand::FIRMWARE)
        ->and($command->parameters)->toBe(['version' => 2, 'size' => strlen($this->image), 'sha256' => hash('sha256', $this->image)]);
    $this->get(route('coops.index'))->assertInertia(fn (Assert $page) => $page
        ->where('coops.data.0.latest_command', null)
        ->where('coops.data.0.latest_firmware_command.display_status', 'queued')
        ->where('coops.data.0.firmware_version', 1)
        ->where('coops.data.0.firmware_release', 2)
    );
});

test('the download requires a valid temporary link and an active firmware command', function () {
    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => now()->getTimestamp(), 'firmware_version' => 1]);
    $command = app(FeedingSchedule::class)->updateFirmware($this->coop, 2, CarbonImmutable::now('UTC'));
    $link = FeederFirmware::downloadUrl($command);

    $this->get(route('iot.firmware.download', $command))->assertForbidden();
    $this->get($link)->assertNotFound();
    $command->update(['status' => 'dispatching']);
    $this->get($link.'&version=100')->assertForbidden();
    $this->get(str_replace('https://', 'http://', $link))->assertForbidden();
    $download = $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
    expect($download->baseResponse->getFile()->getContent())->toBe($this->image);

    $command->update(['status' => 'completed']);
    $this->get($link)->assertNotFound();
    $command->update(['status' => 'accepted']);
    $this->travel(FeedCommand::FIRMWARE_COMMAND_TIMEOUT_SECONDS + FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS + 1)->seconds();
    $this->get($link)->assertForbidden();
});

test('firmware updates avoid feeding slots and preserve the confirmation window', function () {
    $now = CarbonImmutable::now('UTC');
    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => $now->getTimestamp(), 'firmware_version' => 1]);
    DB::table('coop_feeding_schedules')->insert([
        'coop_id' => $this->coop->node_id,
        'feed_time' => $now->setTimezone(config('iot.timezone'))->addMinutes(7)->format('H:i:s'),
    ]);

    $schedule = app(FeedingSchedule::class);
    expect(fn () => $schedule->updateFirmware($this->coop, 2, $now))->toThrow(InvalidArgumentException::class, 'sesi pakan');
    DB::table('coop_feeding_schedules')->where('coop_id', $this->coop->node_id)->delete();
    $command = $schedule->updateFirmware($this->coop, 2, $now);
    $command->update(['status' => 'accepted']);

    $this->travel(300)->seconds();
    $this->artisan('iot:tick')->assertSuccessful();
    expect($command->fresh()->display_status)->toBe('accepted')
        ->and(fn () => $schedule->manual($this->coop->node_id, 200, CarbonImmutable::now('UTC')))
        ->toThrow(InvalidArgumentException::class, 'perintah aktif');

    $this->travel(FeedCommand::FIRMWARE_COMMAND_TIMEOUT_SECONDS + FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS - 300 + 1)->seconds();
    $this->artisan('iot:tick')->assertSuccessful();
    expect($command->fresh()->status)->toBe('unconfirmed');
});

test('firmware success requires the device to report the requested version without affecting feeding logs', function () {
    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => now()->getTimestamp(), 'firmware_version' => 1]);
    $command = app(FeedingSchedule::class)->updateFirmware($this->coop, 2, CarbonImmutable::now('UTC'));
    $mqtt = $this->partialMock(FeedingMqtt::class, function ($mock) use ($command) {
        $mock->shouldReceive('send')->once()->withArgs(fn (FeedCommand $row) => $row->is($command))->andReturnTrue();
    });
    $mqtt->dispatchDeviceCommands();
    $mqtt->dispatchDeviceCommands();

    receiveFirmwareMessage($this->coop, 'ack', ['command_id' => $command->id, 'status' => 'accepted']);
    $ack = ['command_id' => $command->id, 'status' => 'completed', 'reason' => 'firmware_installed'];
    receiveFirmwareMessage($this->coop, 'ack', $ack + ['firmware_version' => 1]);
    expect($command->fresh()->status)->toBe('accepted');

    receiveFirmwareMessage($this->coop, 'ack', $ack + ['firmware_version' => 2]);
    expect($command->fresh()->status)->toBe('completed');
    $this->assertDatabaseCount('feeding_logs', 0);
    $this->assertDatabaseCount('actuation_logs', 0);
});

test('the owner uploads a private firmware release without changing the environment or starting an update', function () {
    config(['iot.firmware_release' => 0]);
    $otherCoop = Coop::factory()->for($this->owner)->create(['node_id' => 'esp32_001122334456']);
    $url = route('coops.firmware.upload', $this->coop);
    $file = fn () => UploadedFile::fake()->createWithContent('firmware.bin', $this->image);

    $this->actingAs(User::factory()->create())->post($url, ['version' => 3, 'firmware' => $file()])->assertNotFound();
    $this->actingAs($this->owner)->post($url, ['version' => 3, 'firmware' => $file()])->assertSessionHasNoErrors();

    $path = FeederFirmware::path($this->coop->node_id, 3);
    Storage::disk('local')->assertExists($path);
    Storage::disk('local')->assertMissing(FeederFirmware::path($otherCoop->node_id, 3));
    expect(Storage::disk('local')->get($path))->toBe($this->image)
        ->and($this->coop->fresh()->firmware_release_version)->toBe(3)
        ->and(FeederFirmware::availableRelease($this->coop->fresh()))->toBe(3)
        ->and(FeederFirmware::availableRelease($otherCoop))->toBeNull();
    $this->assertDatabaseCount('feed_commands', 0);

    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => now()->getTimestamp(), 'firmware_version' => 1]);
    $this->post(route('coops.firmware', $this->coop), ['version' => 3])->assertSessionHasNoErrors();
    $command = FeedCommand::sole();
    expect($command->parameters['sha256'])->toBe(hash('sha256', $this->image));
    $command->update(['status' => 'sent']);
    $download = $this->get(FeederFirmware::downloadUrl($command))->assertOk();
    expect($download->baseResponse->getFile()->getContent())->toBe($this->image);
});

test('firmware upload rejects invalid images and does not overwrite existing versions', function () {
    config(['iot.firmware_release' => 0]);
    $url = route('coops.firmware.upload', $this->coop);
    $file = fn (string $contents, string $name = 'firmware.bin') => UploadedFile::fake()->createWithContent($name, $contents);
    $this->actingAs($this->owner);

    $this->post($url, ['version' => 3, 'firmware' => $file(str_repeat('invalid', 400))])->assertSessionHasErrors('firmware');
    $this->post($url, ['version' => 3, 'firmware' => $file($this->image, 'firmware.txt')])->assertSessionHasErrors('firmware');
    $this->post($url, ['version' => 3, 'firmware' => $file(str_pad($this->image, FeederFirmware::MAX_IMAGE_BYTES + 1024, 'x'))])->assertSessionHasErrors('firmware');
    $this->post($url, ['version' => 3, 'firmware' => $file(substr_replace($this->image, "\x05\x00", 12, 2))])->assertSessionHasErrors('firmware');
    expect($this->coop->fresh()->firmware_release_version)->toBeNull();

    $this->post($url, ['version' => 3, 'firmware' => $file($this->image)])->assertSessionHasNoErrors();
    $this->post($url, ['version' => 3, 'firmware' => $file($this->image)])->assertSessionHasNoErrors();
    $this->post($url, ['version' => 3, 'firmware' => $file($this->image.'changed')])->assertSessionHasErrors('version');
    $this->post($url, ['version' => 2, 'firmware' => $file($this->image)])->assertSessionHasErrors('version');
    expect(Storage::disk('local')->get(FeederFirmware::path($this->coop->node_id, 3)))->toBe($this->image)
        ->and($this->coop->fresh()->firmware_release_version)->toBe(3);
});

test('uploading a newer release preserves the firmware associated with an active OTA command', function () {
    receiveFirmwareMessage($this->coop, 'heartbeat', ['sampled_at' => now()->getTimestamp(), 'firmware_version' => 1]);
    $command = app(FeedingSchedule::class)->updateFirmware($this->coop, 2, CarbonImmutable::now('UTC'));
    $command->update(['status' => 'sent']);
    $newImage = $this->image.'next';

    $this->actingAs($this->owner)->post(route('coops.firmware.upload', $this->coop), [
        'version' => 3, 'firmware' => UploadedFile::fake()->createWithContent('firmware.bin', $newImage),
    ])->assertSessionHasNoErrors();

    expect(FeederFirmware::availableRelease($this->coop->fresh()))->toBe(3);
    $this->post(route('coops.firmware', $this->coop), ['version' => 3])->assertSessionHasErrors('version');
    $this->assertDatabaseCount('feed_commands', 1);
    $download = $this->get(FeederFirmware::downloadUrl($command))->assertOk();
    expect($download->baseResponse->getFile()->getContent())->toBe($this->image);
});
