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
        $payload = json_encode([
            'device_id' => $command->coop_id,
            'command_id' => $command->id,
            'expires_at' => $command->expires_at->getTimestamp(),
            ...($command->operation === FeedCommand::TARE
                ? ['operation' => FeedCommand::TARE]
                : ['target_gram' => $command->target_grams]),
        ], JSON_THROW_ON_ERROR);
        $process = new Process([
            ...$this->client('mosquitto_pub'), '-q', '1', '-t', $topic, '-s',
        ], input: $payload, timeout: 5);
        $process->mustRun();

        DB::transaction(function () use ($command, $topic, $payload) {
            FeedCommand::whereKey($command->id)->whereIn('status', ['queued', 'dispatching'])->update(['status' => 'sent']);
            $this->audit($topic, $payload, 1, 'sent');
        });

        return true;
    }

    public function dispatchTares(): void
    {
        FeedCommand::where('operation', FeedCommand::TARE)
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
                'heartbeat' => $this->heartbeat($deviceId, $data),
                'ack' => $this->acknowledge($deviceId, $data),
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

    private function heartbeat(string $deviceId, array $data): string
    {
        $validator = Validator::make($data, [
            'sampled_at' => ['required', 'integer', 'min:1700000000', 'max:'.(now()->getTimestamp() + 10)],
        ]);
        if ($validator->fails()) {
            return 'invalid';
        }
        $seenAt = CarbonImmutable::createFromTimestampUTC($validator->validated()['sampled_at']);
        if (DeviceStatusLog::where('coop_id', $deviceId)->where('last_seen', '>=', $seenAt)->exists()) {
            return 'duplicate';
        }
        DeviceStatusLog::create([
            'coop_id' => $deviceId,
            'node_id' => $deviceId,
            'connection_status' => 'online',
            'power_status' => 'on',
            'last_seen' => $seenAt,
        ]);

        return 'received';
    }

    private function acknowledge(string $deviceId, array $data): string
    {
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
        ]);
        if ($validator->fails()) {
            return 'invalid';
        }
        $result = $validator->validated() + ['command_id' => $commandId->validated()['command_id']];
        if (in_array($command->status, ['completed', 'failed', 'rejected'], true)
            || ($result['status'] === 'accepted' && ! in_array($command->status, ['queued', 'dispatching', 'sent'], true))) {
            return 'duplicate';
        }

        if ($command->operation === FeedCommand::TARE) {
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
