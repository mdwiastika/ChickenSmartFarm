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

Artisan::command('iot:listen', function (FeedingMqtt $mqtt) {
    $subscriber = $mqtt->subscriber();
    $subscriber->start();
    $buffer = '';
    $nextDeviceCommandCheck = 0;

    try {
        foreach ($subscriber->getIterator(Process::ITER_NON_BLOCKING) as $stream => $chunk) {
            if (hrtime(true) >= $nextDeviceCommandCheck) {
                $mqtt->dispatchDeviceCommands();
                $nextDeviceCommandCheck = hrtime(true) + 1_000_000_000;
            }
            if ($chunk === '') {
                usleep(100_000);

                continue;
            }

            if ($stream === Process::ERR) {
                $this->output->write($chunk, false, OutputInterface::OUTPUT_RAW);

                continue;
            }

            $lines = explode("\n", $buffer.$chunk);
            $buffer = array_pop($lines);
            foreach ($lines as $line) {
                $message = json_decode($line, true);
                if (! is_array($message)) {
                    continue;
                }
                retry(5, fn () => $mqtt->receive($message), 1000, fn (Throwable $error) => $error instanceof QueryException);
            }
        }
    } finally {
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
        $this->error("Perintah {$command->id} sudah kedaluwarsa sebelum dikirim.");

        return 1;
    }

    $this->info("Perintah {$command->id} diterima broker MQTT. Menunggu hasil ESP32.");

    return 0;
})->purpose('Send a manual feeding command to a registered ESP32');

Schedule::command('iot:tick')->everyMinute()->withoutOverlapping(2);
