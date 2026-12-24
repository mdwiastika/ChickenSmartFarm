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
        $local = $now->setTimezone(config('iot.timezone'));

        Coop::whereExists(function ($query) {
            $query->selectRaw('1')->from('coop_feeding_schedules')
                ->whereColumn('coop_feeding_schedules.coop_id', 'coops.node_id');
        })->lazyById(column: 'node_id')->each(function (Coop $coop) use ($now, $local) {
            DB::transaction(function () use ($coop, $now, $local) {
                $coop = Coop::lockForUpdate()->find($coop->node_id);
                if ($coop === null || ! self::isDeviceId($coop->node_id)) {
                    return;
                }

                $times = DB::table('coop_feeding_schedules')->where('coop_id', $coop->node_id)->pluck('feed_time')
                    ->map(fn (string $time) => substr($time, 0, 5));
                $age = $coop->ageOn($local);
                if ($times->isEmpty() || $age < 1 || $age > 42) {
                    return;
                }

                $sample = SensorLog::where('coop_id', $coop->node_id)
                    ->whereNotNull('boot_id')
                    ->where('created_at', '>=', $now->subSeconds(config('iot.sensor_max_age')))
                    ->latest('created_at')
                    ->first();
                if ($sample === null) {
                    return;
                }

                $prediction = $this->model->predict($age, $sample->temperature, $sample->humidity);
                $total = round($prediction['grams_per_bird'] * $coop->population, 1);
                $prediction += [
                    'age_days' => $age,
                    'population' => $coop->population,
                    'sessions' => $times->count(),
                    'total_grams' => $total,
                    'temperature' => $sample->temperature,
                    'humidity' => $sample->humidity,
                    'sampled_at' => $sample->created_at->toIso8601String(),
                    'sampled_at_ms' => $sample->sampled_at_ms,
                ];

                DB::table('daily_feed_targets')->insertOrIgnore([
                    'coop_id' => $coop->node_id,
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

                $slot = $local->startOfMinute();
                foreach ([$slot->subMinute(), $slot] as $due) {
                    if (! $due->isSameDay($local) || ! $times->contains($due->format('H:i'))) {
                        continue;
                    }
                    $scheduledAt = $due->utc();
                    if (FeedCommand::where('coop_id', $coop->node_id)->where('scheduled_at', $scheduledAt)->exists()) {
                        continue;
                    }

                    $target = round($total / $times->count(), 1);
                    if ($target > config('iot.max_feed_grams')) {
                        $this->createCommand($coop, $target, $now, $scheduledAt, $prediction, 'blocked');
                    } elseif (! $this->isBusy($coop, $now)) {
                        $this->createCommand($coop, $target, $now, $scheduledAt, $prediction);
                    }
                }
            });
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

    /** @param array<string, int> $settings */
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
            if (FeederFirmware::availableRelease($coop->node_id) !== $version) {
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
            $nearbyTimes = array_map(fn (int $minutes) => $local->addMinutes($minutes)->format('H:i'), range(-1, 4));
            $scheduled = DB::table('coop_feeding_schedules')->where('coop_id', $coop->node_id)->pluck('feed_time')
                ->contains(fn (string $time) => in_array(substr($time, 0, 5), $nearbyTimes, true));
            if ($scheduled) {
                throw new InvalidArgumentException('Tunggu sampai sesi pakan di sekitar waktu ini selesai.');
            }

            return FeedCommand::create([
                'coop_id' => $coop->node_id,
                'operation' => FeedCommand::FIRMWARE,
                'expires_at' => $now->addSeconds(30),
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
    ): FeedCommand {
        return FeedCommand::create([
            'coop_id' => $coop->node_id,
            'scheduled_at' => $scheduledAt,
            'expires_at' => $now->addSeconds(config('iot.command_timeout')),
            'target_grams' => $target,
            'status' => $status,
            'prediction' => $prediction,
        ]);
    }
}
