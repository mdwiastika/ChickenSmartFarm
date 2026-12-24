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
use Symfony\Component\Process\Process;

class FeedingMqtt
{
    private const TOPIC = 'smartfarm/devices/';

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
        if ($command->expires_at->isPast()) {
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
        $process = new Process([
            ...$this->client('mosquitto_pub'), '-q', '1', '-t', $topic, '-s',
        ], input: $payload, timeout: 5);
        $process->mustRun();

        DB::transaction(function () use ($command, $topic, $auditPayload) {
            FeedCommand::whereKey($command->id)->whereIn('status', ['queued', 'dispatching'])->update(['status' => 'sent']);
            $this->audit($topic, $auditPayload, 1, 'sent');
        });

        return true;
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
                $claimed = FeedCommand::whereKey($command->id)
                    ->where('status', 'queued')->where('expires_at', '>', now())
                    ->update(['status' => 'dispatching']);
                if ($claimed === 0) {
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

    public function receive(array $message): void
    {
        $topic = $message['topic'] ?? '';
        $payload = $message['payload'] ?? '';
        if (! is_string($topic) || ! is_string($payload) || strlen($payload) > 2048
            || ! preg_match('~^smartfarm/devices/(esp32_[a-f0-9]{12})/(telemetry|heartbeat|ack)$~D', $topic, $parts)) {
            return;
        }

        [, $deviceId, $type] = $parts;
        $data = json_decode($payload, true);
        $qos = (int) ($message['qos'] ?? 0);

        DB::transaction(function () use ($type, $deviceId, $data, $topic, $payload, $qos) {
            if (! is_array($data) || ($data['device_id'] ?? null) !== $deviceId) {
                $this->audit($topic, $payload, $qos, 'invalid');

                return;
            }
            $coop = Coop::lockForUpdate()->find($deviceId);
            if ($coop === null) {
                $this->audit($topic, $payload, $qos, 'unregistered');

                return;
            }

            $status = match ($type) {
                'telemetry' => $this->telemetry($deviceId, $data),
                'heartbeat' => $this->heartbeat($coop, $data),
                'ack' => $this->acknowledge($coop, $data),
            };
            $this->audit($topic, $payload, $qos, $status);
        });
    }

    private function telemetry(string $deviceId, array $data): string
    {
        $validator = Validator::make($data, [
            'boot_id' => ['required', 'string', 'regex:/^[a-f0-9]{8}$/D'],
            'seq' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'sampled_at' => ['required', 'integer', 'min:1700000000', 'max:'.(now()->getTimestamp() + 10)],
            'sampled_at_ms' => ['nullable', 'integer', 'min:1700000000000', 'max:'.((int) now()->valueOf() + 10000)],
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
        if ($settings !== null && ! $this->recordHeartbeatSettings($coop, $data['settings_revision'], $settings, $seenAt->getTimestamp())) {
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
     * @return array<string, int>|null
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

    /** @param array<string, int> $settings */
    private function recordHeartbeatSettings(Coop $coop, int $revision, array $settings, int $reportedAt): bool
    {
        if ($revision < ($coop->device_settings['revision'] ?? 0)) {
            return true;
        }

        $command = $revision === 0 ? null : FeedCommand::where('coop_id', $coop->node_id)
            ->where('operation', FeedCommand::SETTINGS)->lockForUpdate()->find($revision);
        if ($command !== null && $settings != ($command->parameters['settings'] ?? null)) {
            return false;
        }

        $recorded = $this->rememberSettings($coop, $revision, $settings, $reportedAt);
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

    /** @param array<string, int> $settings */
    private function rememberSettings(Coop $coop, int $revision, array $settings, int $reportedAt): bool
    {
        $previous = $coop->device_settings;
        $previousRevision = $previous['revision'] ?? 0;
        if ($revision < $previousRevision || ($revision > 0 && $revision === $previousRevision && $settings != $previous['values'])) {
            return false;
        }

        $coop->forceFill(['device_settings' => [
            'values' => $settings,
            'revision' => $revision,
            'reported_at' => max($reportedAt, $previous['reported_at'] ?? 0),
        ]])->save();

        return true;
    }

    private function audit(string $topic, string $payload, int $qos, string $status): void
    {
        MqttMessage::create([
            'topic' => $topic,
            'payload' => $payload,
            'qos' => $qos,
            'status' => $status,
            'received_at' => now(),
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
