<?php

namespace App\Services;

use App\Models\ActuationLog;
use App\Models\Coop;
use App\Models\DeviceStatusLog;
use App\Models\FeedCommand;
use App\Models\FeedingLog;
use App\Models\MqttMessage;
use App\Models\SensorLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class FeedingMqtt
{
    private const TOPIC = 'smartfarm/devices/';

    /** @var array<string, PersistentMqttPublisher> */
    private array $publishers = [];

    private ?string $lineBuffering = null;

    private int $nextPublisherRefresh = 0;

    public function enablePersistentPublishing(): void
    {
        if (config('iot.enabled') && config('iot.mqtt_persistent')) {
            $this->lineBuffering = (new ExecutableFinder)->find('stdbuf');
            $this->maintainPublishers();
        }
    }

    public function maintainPublishers(): void
    {
        if ($this->lineBuffering === null) {
            return;
        }

        foreach ($this->publishers as $deviceId => $publisher) {
            if (! $publisher->running()) {
                unset($this->publishers[$deviceId]);
            }
        }

        if (hrtime(true) < $this->nextPublisherRefresh) {
            return;
        }
        $this->nextPublisherRefresh = hrtime(true) + 30_000_000_000;
        $devices = DB::table('coop_feeding_schedules')->distinct()->pluck('coop_id')
            ->filter(fn (string $id) => FeedingSchedule::isDeviceId($id))->all();

        foreach (array_diff(array_keys($this->publishers), $devices) as $deviceId) {
            $this->publishers[$deviceId]->stop();
            unset($this->publishers[$deviceId]);
        }
        foreach ($devices as $deviceId) {
            $this->warmPublisher($deviceId);
        }
    }

    public function stopPublishers(): void
    {
        foreach ($this->publishers as $publisher) {
            $publisher->stop();
        }
        $this->publishers = [];
    }

    private function warmPublisher(string $deviceId): void
    {
        if ($this->lineBuffering === null || isset($this->publishers[$deviceId])) {
            return;
        }

        try {
            $this->publishers[$deviceId] = new PersistentMqttPublisher([
                $this->lineBuffering, '-oL', '-eL', ...$this->client('mosquitto_pub'), '-q', '1',
                '-i', 'sf-pub-'.bin2hex(random_bytes(8)), '-t', self::TOPIC.$deviceId.'/command', '-l', '-d',
            ]);
        } catch (RuntimeException) {
            report(new RuntimeException('Gagal memulai publisher MQTT persisten. Publisher biasa tetap tersedia.'));
        }
    }

    public function subscriber(): Process
    {
        return new Process([
            ...$this->client('mosquitto_sub'),
            '-i', config('iot.mqtt_client_id'), '-c', '-q', '1', '-R', '-F', '%j',
            '-t', self::TOPIC.'+/telemetry',
            '-t', self::TOPIC.'+/heartbeat',
            '-t', self::TOPIC.'+/ack',
        ], timeout: null);
    }

    public function send(FeedCommand $command): bool
    {
        if ($command->expires_at->isPast() || ($command->status === 'queued' && ! $this->claim($command))
            || $command->status !== 'dispatching') {
            return false;
        }

        $topic = self::TOPIC.$command->coop_id.'/command';
        $commandData = [
            'device_id' => $command->coop_id,
            'command_id' => $command->id,
            'expires_at' => $command->expires_at->getTimestamp(),
            ...match ($command->operation) {
                FeedCommand::TARE => ['operation' => FeedCommand::TARE],
                FeedCommand::SETTINGS => ['operation' => FeedCommand::SETTINGS, ...$command->parameters],
                FeedCommand::FIRMWARE => ['operation' => FeedCommand::FIRMWARE, ...$command->parameters],
                default => ['target_gram' => $command->target_grams],
            },
        ];
        $auditPayload = json_encode($commandData, JSON_THROW_ON_ERROR);
        if ($command->operation === FeedCommand::FIRMWARE) {
            $commandData['url'] = FeederFirmware::downloadUrl($command);
        }
        $payload = json_encode($commandData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timing = ($command->timing ?? []) + ['command_created_at_ms' => null];
        $timing['publish_started_at_ms'] = (int) now()->valueOf();
        $timing['publish_attempts'] = ($timing['publish_attempts'] ?? 0) + 1;
        $timing['broker_ack_at_ms'] = null;
        $timing['publisher'] = null;
        FeedCommand::whereKey($command->id)->update(['timing' => json_encode($timing, JSON_THROW_ON_ERROR)]);

        try {
            $timing['publisher'] = $this->publish($command->coop_id, $topic, $payload);
        } catch (RuntimeException $error) {
            // A retry uses the identical command ID and the ESP32 ledger prevents a second opening.
            if ($command->operation === FeedCommand::FEED) {
                FeedCommand::whereKey($command->id)->where('status', 'dispatching')->update(['status' => 'queued']);
            }
            throw $error;
        }
        $timing['broker_ack_at_ms'] = (int) now()->valueOf();

        DB::transaction(function () use ($command, $topic, $auditPayload, $timing) {
            FeedCommand::whereKey($command->id)->whereIn('status', ['queued', 'dispatching'])->update(['status' => 'sent']);
            FeedCommand::whereKey($command->id)->update(['timing' => json_encode($timing, JSON_THROW_ON_ERROR)]);
            $this->audit($topic, $auditPayload, 1, 'sent', $timing['broker_ack_at_ms']);
        });

        return true;
    }

    private function claim(FeedCommand $command): bool
    {
        $claimed = FeedCommand::whereKey($command->id)->where('status', 'queued')->where('expires_at', '>', now())
            ->update(['status' => 'dispatching']);
        if ($claimed === 0) {
            return false;
        }

        $command->status = 'dispatching';

        return true;
    }

    private function publish(string $deviceId, string $topic, string $payload): string
    {
        $this->warmPublisher($deviceId);
        if (isset($this->publishers[$deviceId])) {
            try {
                if ($this->publishers[$deviceId]->publish($payload)) {
                    return 'persistent';
                }
            } catch (RuntimeException $error) {
                $this->publishers[$deviceId]->stop();
                unset($this->publishers[$deviceId]);
                throw $error;
            }
        }

        $process = new Process([
            ...$this->client('mosquitto_pub'), '-q', '1', '-t', $topic, '-s',
        ], input: $payload, timeout: 5);
        try {
            if ($process->run() === 0) {
                return 'one_shot';
            }
        } catch (RuntimeException $error) {
            throw new RuntimeException('Publish MQTT gagal atau melewati batas waktu.');
        }

        throw new RuntimeException('Broker MQTT belum mengonfirmasi pengiriman.');
    }

    public function dispatchDeviceCommands(): void
    {
        $operations = [FeedCommand::TARE, FeedCommand::SETTINGS];
        if (config('iot.enabled')) {
            $operations[] = FeedCommand::FIRMWARE;
        }

        FeedCommand::whereIn('operation', $operations)
            ->where('status', 'queued')->where('expires_at', '>', now())->orderBy('id')->limit(5)
            ->get()->each(function (FeedCommand $command) {
                if (! $this->claim($command)) {
                    return;
                }

                try {
                    $this->send($command);
                } catch (RuntimeException $error) {
                    // A timeout can occur after the broker accepts the command.
                    report($error);
                }
            });
    }

    public function receive(array $message, ?CarbonImmutable $receivedAt = null): ?SensorLog
    {
        $topic = $message['topic'] ?? '';
        $payload = $message['payload'] ?? '';
        if (! is_string($topic) || ! is_string($payload) || strlen($payload) > 2048
            || ! preg_match('~^smartfarm/devices/(esp32_[a-f0-9]{12})/(telemetry|heartbeat|ack)$~D', $topic, $parts)) {
            return null;
        }

        [, $deviceId, $type] = $parts;
        $data = json_decode($payload, true);
        $qos = (int) ($message['qos'] ?? 0);
        $receivedAtMs = (int) ($receivedAt ?? CarbonImmutable::now('UTC'))->valueOf();

        $status = DB::transaction(function () use ($type, $deviceId, $data, $topic, $payload, $qos, $receivedAtMs) {
            if (! is_array($data) || ($data['device_id'] ?? null) !== $deviceId) {
                $this->audit($topic, $payload, $qos, 'invalid', $receivedAtMs);

                return 'invalid';
            }
            $coop = Coop::lockForUpdate()->find($deviceId);
            if ($coop === null) {
                $this->audit($topic, $payload, $qos, 'unregistered', $receivedAtMs);

                return 'unregistered';
            }

            $status = match ($type) {
                'telemetry' => $this->telemetry($deviceId, $data, $receivedAtMs),
                'heartbeat' => $this->heartbeat($coop, $data),
                'ack' => $this->acknowledge($coop, $data),
            };
            $this->audit($topic, $payload, $qos, $status, $receivedAtMs);

            return $status;
        });

        if ($type !== 'telemetry' || $status !== 'received' || ! config('iot.enabled')) {
            return null;
        }

        return SensorLog::where('coop_id', $deviceId)->where('boot_id', $data['boot_id'])
            ->where('sequence', $data['seq'])->where('created_at', CarbonImmutable::createFromTimestampUTC($data['sampled_at']))->first();
    }

    private function telemetry(string $deviceId, array $data, int $receivedAtMs): string
    {
        $validator = Validator::make($data, [
            'boot_id' => ['required', 'string', 'regex:/^[a-f0-9]{8}$/D'],
            'seq' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'sampled_at' => ['required', 'integer', 'min:1700000000', 'max:'.(now()->getTimestamp() + 10)],
            'sampled_at_ms' => ['nullable', 'integer', 'min:1700000000000', 'max:'.((int) now()->valueOf() + 10000)],
            'sampled_uptime_ms' => ['nullable', 'integer', 'min:0'],
            'suhu' => ['required', 'numeric', 'between:-40,125'],
            'rh' => ['required', 'numeric', 'between:0,100'],
            'berat_gram' => ['present', 'nullable', 'numeric', 'between:0,10000'],
        ]);
        if ($validator->fails()) {
            return 'invalid';
        }
        $reading = $validator->validated();
        $inserted = SensorLog::insertOrIgnore([
            'coop_id' => $deviceId,
            'boot_id' => $reading['boot_id'],
            'sequence' => $reading['seq'],
            'sampled_at_ms' => $reading['sampled_at_ms'] ?? null,
            'sampled_uptime_ms' => $reading['sampled_uptime_ms'] ?? null,
            'received_at_ms' => $receivedAtMs,
            'temperature' => $reading['suhu'],
            'humidity' => $reading['rh'],
            'thi_value' => FeedingModel::thi($reading['suhu'], $reading['rh']),
            'feed_weight_actual' => $reading['berat_gram'],
            'created_at' => CarbonImmutable::createFromTimestampUTC($reading['sampled_at']),
        ]);

        return $inserted ? 'received' : 'duplicate';
    }

    private function heartbeat(Coop $coop, array $data): string
    {
        $validator = Validator::make($data, [
            'sampled_at' => ['required', 'integer', 'min:1700000000', 'max:'.(now()->getTimestamp() + 10)],
            'firmware_version' => ['sometimes', 'integer', 'min:1', 'max:'.FeederFirmware::MAX_VERSION],
            'health' => ['sometimes', 'required', 'array:sht31,load_cell,servo_pwm', 'required_array_keys:sht31,load_cell,servo_pwm'],
            'health.sht31' => ['required_with:health', 'string', 'in:ok,unavailable'],
            'health.load_cell' => ['required_with:health', 'string', 'in:ok,unstable,uncalibrated,calibrating,unavailable'],
            'health.servo_pwm' => ['required_with:health', 'string', 'in:active,unavailable'],
        ]);
        if ($validator->fails()) {
            return 'invalid';
        }
        $settings = null;
        if (array_key_exists('settings', $data) || array_key_exists('settings_revision', $data)) {
            $settings = $this->reportedSettings($data);
            if ($settings === null) {
                return 'invalid';
            }
        }
        $heartbeat = $validator->validated();
        $seenAt = CarbonImmutable::createFromTimestampUTC($heartbeat['sampled_at']);
        if (DeviceStatusLog::where('coop_id', $coop->node_id)->where('last_seen', '>=', $seenAt)->exists()) {
            return 'duplicate';
        }
        if ($settings !== null && ! $this->recordHeartbeatSettings($coop, $data['settings_revision'], $settings, $seenAt->getTimestamp(), array_key_exists('close_lead_ranges', $data['settings']))) {
            return 'invalid';
        }
        $health = $heartbeat['health'] ?? [];
        if (isset($heartbeat['firmware_version'])) {
            $health['firmware_version'] = (int) $heartbeat['firmware_version'];
        }
        DeviceStatusLog::create([
            'coop_id' => $coop->node_id,
            'node_id' => $coop->node_id,
            'connection_status' => 'online',
            'power_status' => 'on',
            'last_seen' => $seenAt,
            'component_health' => $health ?: null,
        ]);

        return 'received';
    }

    private function acknowledge(Coop $coop, array $data): string
    {
        $deviceId = $coop->node_id;
        $commandId = Validator::make($data, ['command_id' => ['required', 'integer', 'min:1']]);
        if ($commandId->fails()) {
            return 'invalid';
        }
        $command = FeedCommand::where('coop_id', $deviceId)->lockForUpdate()->find($commandId->validated()['command_id']);
        if ($command === null || $command->status === 'blocked') {
            return 'unknown_command';
        }

        $weightRules = ['nullable', 'numeric', 'between:0,10000'];
        if ($command->operation === FeedCommand::FEED) {
            $weightRules[] = 'required_if:status,completed';
        }
        $validator = Validator::make($data, [
            'status' => ['required', 'in:accepted,completed,failed,rejected'],
            'start_grams' => $weightRules,
            'end_grams' => $weightRules,
            'actuated_at_ms' => ['nullable', 'integer', 'min:1700000000000', 'max:'.((int) now()->valueOf() + 10000)],
            'actuated_uptime_ms' => ['nullable', 'required_with:actuated_boot_id', 'integer', 'min:0'],
            'actuated_boot_id' => ['nullable', 'required_with:actuated_uptime_ms', 'string', 'regex:/^[a-f0-9]{8}$/D'],
            'reason' => ['nullable', 'string', 'max:80'],
            'firmware_version' => ['sometimes', 'integer', 'min:1', 'max:'.FeederFirmware::MAX_VERSION],
        ]);
        if ($validator->fails()) {
            return 'invalid';
        }
        $result = $validator->validated() + ['command_id' => $commandId->validated()['command_id']];
        if (in_array($command->status, ['completed', 'failed', 'rejected'], true)
            || ($result['status'] === 'accepted' && ! in_array($command->status, ['queued', 'dispatching', 'sent'], true))) {
            return 'duplicate';
        }

        if ($command->operation === FeedCommand::SETTINGS && $result['status'] === 'completed') {
            $settings = $this->reportedSettings($data);
            if ($settings === null || $data['settings_revision'] !== (int) $command->id
                || ($result['reason'] ?? null) !== 'settings_saved' || $settings != $command->parameters['settings']) {
                return 'invalid';
            }

            $result['settings'] = $settings;
            $result['settings_revision'] = $data['settings_revision'];
            $this->rememberSettings($coop, $data['settings_revision'], $settings, now()->getTimestamp());
        }

        if ($command->operation === FeedCommand::FIRMWARE && $result['status'] === 'completed'
            && (($result['firmware_version'] ?? null) !== $command->parameters['version']
                || ($result['reason'] ?? null) !== 'firmware_installed')) {
            return 'invalid';
        }

        if ($command->operation !== FeedCommand::FEED) {
            $command->update(['status' => $result['status'], 'result' => $result]);

            return 'acknowledged';
        }

        $result['actual_grams'] = null;
        if (isset($result['start_grams'], $result['end_grams'])) {
            $difference = $result['start_grams'] - $result['end_grams'];
            if ($difference >= 0) {
                $result['actual_grams'] = round($difference, 1);
            } else {
                $result['measurement_error'] = 'end_weight_above_start';
                if ($result['status'] === 'completed') {
                    $result['status'] = 'failed';
                }
            }
        }
        $command->update(['status' => $result['status'], 'result' => $result]);
        ActuationLog::create([
            'coop_id' => $deviceId,
            'fuzzy_target_g' => $command->target_grams,
            'servo_status' => $result['status'],
        ]);
        if ($result['status'] !== 'accepted') {
            FeedingLog::create([
                'coop_id' => $deviceId,
                'target_feed' => $command->target_grams / 1000,
                'actual_feed' => isset($result['actual_grams']) ? $result['actual_grams'] / 1000 : null,
                'feed_waste' => null,
                'status' => $result['status'] === 'completed' ? 'Completed' : 'Gagal',
                'timestamp' => now(),
            ]);
        }

        return 'acknowledged';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int|list<array{min_grams: int, lead_grams: int}>>|null
     */
    private function reportedSettings(array $data): ?array
    {
        $revision = $data['settings_revision'] ?? null;
        if (! is_int($revision) || $revision < 0 || ! is_array($data['settings'] ?? null)) {
            return null;
        }

        $validator = FeederSettings::validator($data['settings']);

        return $validator->fails() ? null : FeederSettings::integers($validator->validated());
    }

    /** @param array<string, int|list<array{min_grams: int, lead_grams: int}>> $settings */
    private function recordHeartbeatSettings(Coop $coop, int $revision, array $settings, int $reportedAt, bool $supportsRanges): bool
    {
        if ($revision < ($coop->device_settings['revision'] ?? 0)) {
            return true;
        }

        $command = $revision === 0 ? null : FeedCommand::where('coop_id', $coop->node_id)
            ->where('operation', FeedCommand::SETTINGS)->lockForUpdate()->find($revision);
        if ($command !== null && $settings != ($command->parameters['settings'] ?? null)) {
            return false;
        }

        $recorded = $this->rememberSettings($coop, $revision, $settings, $reportedAt, $supportsRanges);
        if ($recorded && $command !== null && in_array($command->status, ['dispatching', 'sent', 'accepted', 'unconfirmed'], true)) {
            $command->update([
                'status' => 'completed',
                'result' => [
                    'command_id' => $command->id,
                    'status' => 'completed',
                    'reason' => 'settings_saved',
                    'settings' => $settings,
                    'settings_revision' => $revision,
                    'confirmed_via' => 'heartbeat',
                ],
            ]);
        }

        return $recorded;
    }

    /** @param array<string, int|list<array{min_grams: int, lead_grams: int}>> $settings */
    private function rememberSettings(Coop $coop, int $revision, array $settings, int $reportedAt, ?bool $supportsRanges = null): bool
    {
        $previous = $coop->device_settings;
        $previousRevision = $previous['revision'] ?? 0;
        if ($revision < $previousRevision || ($revision > 0 && $revision === $previousRevision && $settings != $previous['values'])) {
            return false;
        }

        $coop->forceFill(['device_settings' => [
            'values' => $settings,
            'supports_close_lead_ranges' => $supportsRanges ?? $previous['supports_close_lead_ranges'] ?? false,
            'revision' => $revision,
            'reported_at' => max($reportedAt, $previous['reported_at'] ?? 0),
        ]])->save();

        return true;
    }

    private function audit(string $topic, string $payload, int $qos, string $status, int $receivedAtMs): void
    {
        MqttMessage::create([
            'topic' => $topic,
            'payload' => $payload,
            'qos' => $qos,
            'status' => $status,
            'received_at' => CarbonImmutable::createFromTimestampMs($receivedAtMs, 'UTC'),
            'received_at_ms' => $receivedAtMs,
        ]);
    }

    /** @return list<string> */
    private function client(string $executable): array
    {
        $config = config('iot.mqtt_client_config');
        $ca = config('iot.mqtt_ca');
        if (! is_string($config) || ! is_readable($config) || ! is_string($ca) || ! is_readable($ca)) {
            throw new RuntimeException('Siapkan MQTT_CLIENT_CONFIG dan MQTT_CA sebelum menghubungkan Laravel ke broker.');
        }

        $authArgs = [];
        foreach (file($config, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            array_push($authArgs, ...preg_split('/\s+/', $trimmed, 2));
        }

        return [$executable, ...$authArgs, '-h', config('iot.mqtt_host'), '-p', (string) config('iot.mqtt_port'), '--cafile', $ca, '-V', 'mqttv311'];
    }
}
