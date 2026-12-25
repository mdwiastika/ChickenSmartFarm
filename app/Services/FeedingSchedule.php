<?php

namespace App\Services;

use App\Models\Coop;
use App\Models\FeedCommand;
use App\Models\SensorLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FeedingSchedule
{
    public function __construct(private FeedingModel $model) {}

    public function prepare(CarbonImmutable $now): void
    {
        Coop::whereExists(function ($query) {
            $query->selectRaw('1')->from('coop_feeding_schedules')
                ->whereColumn('coop_feeding_schedules.coop_id', 'coops.node_id');
        })->lazyById(column: 'node_id')->each(function (Coop $coop) use ($now) {
            $this->prepareCoop($coop->node_id, $now);
        });
    }

    public function prepareFromTelemetry(SensorLog $sample, CarbonImmutable $now): ?FeedCommand
    {
        if (! config('iot.enabled') || $sample->created_at->lt($now->subSeconds(10))) {
            return null;
        }

        $slot = $now->setTimezone(config('iot.timezone'))->startOfMinute();
        if (! DB::table('coop_feeding_schedules')->where('coop_id', $sample->coop_id)
            ->whereIn('feed_time', [$slot->format('H:i:s'), $slot->format('H:i'), $slot->subMinute()->format('H:i:s'), $slot->subMinute()->format('H:i')])->exists()) {
            return null;
        }

        return $this->prepareCoop($sample->coop_id, $now, $sample);
    }

    private function prepareCoop(string $deviceId, CarbonImmutable $now, ?SensorLog $liveSample = null): ?FeedCommand
    {
        if (! self::isDeviceId($deviceId)) {
            return null;
        }

        return DB::transaction(function () use ($deviceId, $now, $liveSample) {
            $coop = Coop::lockForUpdate()->find($deviceId);
            if ($coop === null) {
                return null;
            }

            $local = $now->setTimezone(config('iot.timezone'));
            $times = DB::table('coop_feeding_schedules')->where('coop_id', $deviceId)->pluck('feed_time')
                ->map(fn (string $time) => substr($time, 0, 5));
            $age = $coop->ageOn($local);
            if ($times->isEmpty() || $age < 1 || $age > 42) {
                return null;
            }

            $slot = $local->startOfMinute();
            // The minute scheduler is the fallback for the previous slot. The listener owns the current slot.
            $candidateSlots = $liveSample === null ? [$slot->subMinute()] : [$slot->subMinute(), $slot];
            $dueSlots = collect($candidateSlots)->filter(function (CarbonImmutable $due) use ($local, $times, $deviceId) {
                return $due->isSameDay($local) && $times->contains($due->format('H:i'))
                    && ! FeedCommand::where('coop_id', $deviceId)->where('scheduled_at', $due->utc())->exists();
            });
            if ($liveSample !== null && ($dueSlots->isEmpty() || $this->isBusy($coop, $now))) {
                return null;
            }

            $sample = $liveSample ?? SensorLog::where('coop_id', $deviceId)
                ->whereNotNull('boot_id')
                ->where('created_at', '>=', $now->subSeconds(config('iot.sensor_max_age')))
                ->latest('created_at')->orderByDesc('id')->first();
            if ($sample === null) {
                return null;
            }

            $inferenceStartedAt = (int) now()->valueOf();
            $prediction = $this->model->predict($age, $sample->temperature, $sample->humidity);
            $total = round($prediction['grams_per_bird'] * $coop->population, 1);
            $inferenceFinishedAt = (int) now()->valueOf();
            $prediction += [
                'age_days' => $age,
                'population' => $coop->population,
                'sessions' => $times->count(),
                'total_grams' => $total,
                'temperature' => $sample->temperature,
                'humidity' => $sample->humidity,
                'sampled_at' => $sample->created_at->toIso8601String(),
                'sampled_at_ms' => $sample->sampled_at_ms,
                'sampled_uptime_ms' => $sample->sampled_uptime_ms,
                'sample_boot_id' => $sample->boot_id,
                'sample_sequence' => $sample->sequence,
            ];

            DB::table('daily_feed_targets')->insertOrIgnore([
                'coop_id' => $deviceId,
                'feeding_date' => $local->toDateString(),
                'age_days' => $age,
                'population' => $coop->population,
                'grams_per_bird' => $prediction['grams_per_bird'],
                'total_grams' => $total,
                'temperature' => $sample->temperature,
                'humidity' => $sample->humidity,
                'model_version' => $prediction['version'],
                'sampled_at' => $sample->created_at,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $target = round($total / $times->count(), 1);
            foreach ($dueSlots as $due) {
                $scheduledAt = $due->utc();
                // A session uses a reading collected at or after its due time.
                if ($sample->created_at->lt($scheduledAt)) {
                    continue;
                }
                $timing = [
                    'trigger' => $liveSample === null ? 'scheduler' : 'telemetry',
                    'telemetry_received_at_ms' => $sample->received_at_ms,
                    'inference_started_at_ms' => $inferenceStartedAt,
                    'inference_finished_at_ms' => $inferenceFinishedAt,
                ];
                if ($target > config('iot.max_feed_grams')) {
                    $this->createCommand($coop, $target, $now, $scheduledAt, $prediction, 'blocked', $timing);
                } elseif (! $this->isBusy($coop, $now)) {
                    return $this->createCommand($coop, $target, $now, $scheduledAt, $prediction, timing: $timing);
                }
            }

            return null;
        });
    }

    public function manual(string $deviceId, float $target, CarbonImmutable $now): FeedCommand
    {
        if (! self::isDeviceId($deviceId) || ! is_finite($target) || $target < 0.1 || $target > config('iot.max_feed_grams')) {
            throw new InvalidArgumentException('ID ESP32 atau target gram tidak valid.');
        }

        return DB::transaction(function () use ($deviceId, $target, $now) {
            $coop = Coop::lockForUpdate()->find($deviceId);
            if ($coop === null || $this->isBusy($coop, $now)) {
                throw new InvalidArgumentException('Kandang belum terdaftar atau masih memiliki perintah aktif.');
            }

            return $this->createCommand($coop, round($target, 1), $now);
        });
    }

    public function tare(Coop $coop, CarbonImmutable $now): FeedCommand
    {
        if (! self::isDeviceId($coop->node_id)) {
            throw new InvalidArgumentException('Daftarkan Node ID ESP32 yang valid terlebih dahulu.');
        }

        return DB::transaction(function () use ($coop, $now) {
            $coop = Coop::lockForUpdate()->findOrFail($coop->node_id);
            if ($this->isBusy($coop, $now)) {
                throw new InvalidArgumentException('Tunggu perintah aktif selesai sebelum mengkalibrasi.');
            }

            return FeedCommand::create([
                'coop_id' => $coop->node_id,
                'operation' => FeedCommand::TARE,
                'expires_at' => $now->addSeconds(15),
                'target_grams' => 0,
                'status' => 'queued',
            ]);
        });
    }

    /** @param array<string, int|list<array{min_grams: int, lead_grams: int}>> $settings */
    public function configureDevice(Coop $coop, array $settings, bool $hopperEmpty, CarbonImmutable $now): FeedCommand
    {
        if (! self::isDeviceId($coop->node_id)) {
            throw new InvalidArgumentException('Daftarkan Node ID ESP32 yang valid terlebih dahulu.');
        }

        return DB::transaction(function () use ($coop, $settings, $hopperEmpty, $now) {
            $coop = Coop::lockForUpdate()->findOrFail($coop->node_id);
            if (! FeederSettings::recentlyReported($coop, $now)) {
                throw new InvalidArgumentException('Tunggu ESP32 dengan firmware terbaru terhubung dan melaporkan setelannya.');
            }
            if ($this->isBusy($coop, $now)) {
                throw new InvalidArgumentException('Tunggu perintah aktif selesai sebelum mengubah pengaturan alat.');
            }
            if (! empty($settings['close_lead_ranges']) && ! ($coop->device_settings['supports_close_lead_ranges'] ?? false)) {
                throw new InvalidArgumentException('Pasang firmware v6 atau lebih baru dan tunggu laporan setelan ESP32.');
            }
            if ($settings['servo_closed_deg'] !== $coop->device_settings['values']['servo_closed_deg'] && ! $hopperEmpty) {
                throw ValidationException::withMessages(['hopper_empty' => 'Kosongkan hopper sebelum mengubah sudut tutup.']);
            }

            return FeedCommand::create([
                'coop_id' => $coop->node_id,
                'operation' => FeedCommand::SETTINGS,
                'expires_at' => $now->addSeconds(15),
                'target_grams' => 0,
                'status' => 'queued',
                'parameters' => ['settings' => $settings, 'hopper_empty' => $hopperEmpty],
            ]);
        });
    }

    public static function isDeviceId(string $deviceId): bool
    {
        return preg_match('/^esp32_[0-9a-f]{12}$/D', $deviceId) === 1;
    }

    public function updateFirmware(Coop $coop, int $version, CarbonImmutable $now): FeedCommand
    {
        return DB::transaction(function () use ($coop, $version, $now) {
            $coop = Coop::lockForUpdate()->findOrFail($coop->node_id);
            if (FeederFirmware::availableRelease($coop) !== $version) {
                throw new InvalidArgumentException('Rilis firmware ini belum tersedia untuk perangkat.');
            }
            $heartbeat = $coop->deviceStatusLogs()->latest('last_seen')->first();
            $current = FeederFirmware::version($heartbeat, $now);
            if ($current === null || $version <= $current) {
                throw new InvalidArgumentException('ESP32 harus online, mendukung OTA, dan menjalankan versi yang lebih lama.');
            }
            if ($this->isBusy($coop, $now)) {
                throw new InvalidArgumentException('Tunggu perintah aktif selesai sebelum memperbarui firmware.');
            }

            $local = $now->setTimezone(config('iot.timezone'));
            $updateMinutes = (int) ceil((FeedCommand::FIRMWARE_COMMAND_TIMEOUT_SECONDS + FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS) / 60);
            $nearbyTimes = array_map(fn (int $minutes) => $local->addMinutes($minutes)->format('H:i'), range(-1, $updateMinutes));
            $scheduled = DB::table('coop_feeding_schedules')->where('coop_id', $coop->node_id)->pluck('feed_time')
                ->contains(fn (string $time) => in_array(substr($time, 0, 5), $nearbyTimes, true));
            if ($scheduled) {
                throw new InvalidArgumentException('Tunggu sampai sesi pakan di sekitar waktu ini selesai.');
            }

            return FeedCommand::create([
                'coop_id' => $coop->node_id,
                'operation' => FeedCommand::FIRMWARE,
                'expires_at' => $now->addSeconds(FeedCommand::FIRMWARE_COMMAND_TIMEOUT_SECONDS),
                'target_grams' => 0,
                'status' => 'queued',
                'parameters' => FeederFirmware::image($coop->node_id, $version),
            ]);
        });
    }

    private function isBusy(Coop $coop, CarbonImmutable $now): bool
    {
        return FeedCommand::where('coop_id', $coop->node_id)
            ->whereIn('status', FeedCommand::ACTIVE_STATUSES)
            ->where(function ($query) use ($now) {
                $query->where('expires_at', '>=', $now->subSeconds(3))
                    ->orWhere(function ($query) use ($now) {
                        $query->where('operation', FeedCommand::FEED)
                            ->where('expires_at', '>=', $now->subSeconds(FeedCommand::FEED_RESULT_GRACE_SECONDS));
                    })->orWhere(function ($query) use ($now) {
                        $query->where('operation', FeedCommand::FIRMWARE)
                            ->where('expires_at', '>=', $now->subSeconds(FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS));
                    });
            })
            ->exists();
    }

    private function createCommand(
        Coop $coop,
        float $target,
        CarbonImmutable $now,
        ?CarbonImmutable $scheduledAt = null,
        ?array $prediction = null,
        string $status = 'queued',
        ?array $timing = null,
    ): FeedCommand {
        return FeedCommand::create([
            'coop_id' => $coop->node_id,
            'scheduled_at' => $scheduledAt,
            'expires_at' => $now->addSeconds(config('iot.command_timeout')),
            'target_grams' => $target,
            'status' => $status,
            'prediction' => $prediction,
            'timing' => ($timing ?? ['trigger' => 'manual']) + ['command_created_at_ms' => (int) now()->valueOf()],
        ]);
    }
}
