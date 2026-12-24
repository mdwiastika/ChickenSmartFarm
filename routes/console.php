<?php

use App\Models\FeedCommand;
use App\Services\FeedingMqtt;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('iot:listen', function (FeedingMqtt $mqtt, FeedingSchedule $feeding) {
    $subscriber = $mqtt->subscriber();
    $subscriber->start();
    $buffer = '';
    $nextDeviceCommandCheck = 0;

    try {
        $mqtt->enablePersistentPublishing();
        foreach ($subscriber->getIterator(Process::ITER_NON_BLOCKING) as $stream => $chunk) {
            if ($stream === Process::ERR) {
                $this->output->write($chunk, false, OutputInterface::OUTPUT_RAW);
            } elseif ($chunk !== '') {
                $lines = explode("\n", $buffer.$chunk);
                $buffer = array_pop($lines);
                foreach ($lines as $line) {
                    $message = json_decode($line, true);
                    if (! is_array($message)) {
                        continue;
                    }
                    $receivedAt = CarbonImmutable::now('UTC');
                    $sample = retry(5, fn () => $mqtt->receive($message, $receivedAt), 1000, fn (Throwable $error) => $error instanceof QueryException);
                    if ($sample === null) {
                        continue;
                    }
                    try {
                        $command = $feeding->prepareFromTelemetry($sample, CarbonImmutable::now('UTC'));
                        if ($command !== null) {
                            $mqtt->send($command);
                        }
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            }
            if (hrtime(true) >= $nextDeviceCommandCheck) {
                $mqtt->maintainPublishers();
                $mqtt->dispatchDeviceCommands();
                $nextDeviceCommandCheck = hrtime(true) + 1_000_000_000;
            }
            if ($chunk === '') {
                usleep(10000);
            }
        }
    } finally {
        $mqtt->stopPublishers();
        $subscriber->stop(1);
    }

    return $subscriber->getExitCode() ?: 1;
})->purpose('Receive ESP32 telemetry, heartbeat and feed results from Mosquitto');

Artisan::command('iot:tick', function (FeedingSchedule $feeding, FeedingMqtt $mqtt) {
    if (! config('iot.enabled')) {
        return 0;
    }

    $now = CarbonImmutable::now('UTC');
    FeedCommand::whereIn('status', FeedCommand::ACTIVE_STATUSES)
        ->where('expires_at', '<', $now->subSeconds(FeedCommand::FEED_RESULT_GRACE_SECONDS))
        ->where(fn ($query) => $query->where('operation', '!=', FeedCommand::FIRMWARE)
            ->orWhere('expires_at', '<', $now->subSeconds(FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS)))
        ->update(['status' => 'unconfirmed']);
    $feeding->prepare($now);

    FeedCommand::where('operation', FeedCommand::FEED)->where('status', 'queued')->where('expires_at', '>', $now)->lazyById()
        ->each(function (FeedCommand $command) use ($mqtt) {
            try {
                $mqtt->send($command);
            } catch (RuntimeException $error) {
                report($error);
                $this->warn("Perintah {$command->id} masih dalam antrean.");
            }
        });

    return 0;
})->purpose('Calculate fresh feed targets and publish due feeding commands');

Artisan::command('iot:feed {device_id} {grams}', function (FeedingSchedule $feeding, FeedingMqtt $mqtt) {
    if (! config('iot.enabled') || ! is_numeric($this->argument('grams'))) {
        $this->error('Aktifkan IOT_ENABLED dan masukkan target dalam gram.');

        return 1;
    }

    try {
        $command = $feeding->manual($this->argument('device_id'), (float) $this->argument('grams'), CarbonImmutable::now('UTC'));
    } catch (InvalidArgumentException $error) {
        $this->error($error->getMessage());

        return 1;
    }

    $this->info("Perintah {$command->id} tercatat untuk {$command->target_grams} g.");
    if (! $mqtt->send($command)) {
        $this->error("Perintah {$command->id} sudah kedaluwarsa atau sedang diproses. Periksa status perintah.");

        return 1;
    }

    $this->info("Perintah {$command->id} diterima broker MQTT. Menunggu hasil ESP32.");

    return 0;
})->purpose('Send a manual feeding command to a registered ESP32');

Artisan::command('iot:latency {device_id} {--limit=50}', function () {
    $deviceId = $this->argument('device_id');
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
    if (! FeedingSchedule::isDeviceId($deviceId) || $limit === false) {
        $this->error('Node ID atau jumlah data tidak valid.');

        return 1;
    }

    $output = fopen('php://temp', 'w+');
    fputcsv($output, [
        'id', 'jadwal_wib', 'status', 'trigger', 'publisher', 'publish_attempts', 'sampled_at_ms', 'received_at_ms',
        'inference_started_at_ms', 'inference_finished_at_ms', 'command_created_at_ms', 'publish_started_at_ms',
        'broker_ack_at_ms', 'actuated_at_ms', 'sensor_ke_laravel_ms', 'inferensi_ms',
        'publish_ke_puback_ms', 'publish_ke_servo_ms', 'end_to_end_ms',
        'sampled_uptime_ms', 'actuated_uptime_ms', 'sample_boot_id', 'actuated_boot_id', 'end_to_end_basis',
    ], ',', '"', '');

    $difference = fn ($end, $start) => $end === null || $start === null || $end < $start ? null : $end - $start;
    FeedCommand::where('coop_id', $deviceId)->where('operation', FeedCommand::FEED)
        ->whereNotNull('scheduled_at')->whereNotNull('timing')->latest('id')->limit($limit)->get()->reverse()
        ->each(function (FeedCommand $command) use ($output, $difference) {
            $timing = $command->timing;
            $sample = $command->prediction['sampled_at_ms'] ?? null;
            $received = $timing['telemetry_received_at_ms'] ?? null;
            $start = $timing['inference_started_at_ms'] ?? null;
            $end = $timing['inference_finished_at_ms'] ?? null;
            $publish = $timing['publish_started_at_ms'] ?? null;
            $ack = $timing['broker_ack_at_ms'] ?? null;
            $actuated = $command->result['actuated_at_ms'] ?? null;
            $sampleUptime = $command->prediction['sampled_uptime_ms'] ?? null;
            $actuatedUptime = $command->result['actuated_uptime_ms'] ?? null;
            $sampleBootId = $command->prediction['sample_boot_id'] ?? null;
            $actuatedBootId = $command->result['actuated_boot_id'] ?? null;
            $endToEnd = null;
            $basis = null;
            if ($sampleUptime === null && $actuatedUptime === null) {
                $endToEnd = $difference($actuated, $sample);
                $basis = $endToEnd === null ? null : 'wall_clock';
            } elseif ($sampleBootId !== null && $sampleBootId === $actuatedBootId) {
                $endToEnd = $difference($actuatedUptime, $sampleUptime);
                $basis = $endToEnd === null ? null : 'monotonic';
            }
            fputcsv($output, [
                $command->id, $command->scheduled_at->tz('Asia/Jakarta')->format('Y-m-d H:i:s'),
                $command->status, $timing['trigger'] ?? null, $timing['publisher'] ?? null, $timing['publish_attempts'] ?? null,
                $sample, $received, $start, $end, $timing['command_created_at_ms'] ?? null, $publish, $ack, $actuated,
                $difference($received, $sample), $difference($end, $start), $difference($ack, $publish),
                $difference($actuated, $publish), $endToEnd,
                $sampleUptime, $actuatedUptime, $sampleBootId, $actuatedBootId, $basis,
            ], ',', '"', '');
        });
    rewind($output);
    $this->output->write(stream_get_contents($output), false, OutputInterface::OUTPUT_RAW);
    fclose($output);

    return 0;
})->purpose('Export measured scheduled feeding latency stages as CSV');

Schedule::command('iot:tick')->everyMinute()->withoutOverlapping(2);
