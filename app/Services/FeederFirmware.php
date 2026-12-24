<?php

namespace App\Services;

use App\Models\DeviceStatusLog;
use App\Models\FeedCommand;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use RuntimeException;

class FeederFirmware
{
    public const MAX_VERSION = 2147483647;

    private const MAX_IMAGE_BYTES = 0x140000;

    public static function version(?DeviceStatusLog $heartbeat, CarbonInterface $now): ?int
    {
        if ($heartbeat?->connection_status !== 'online' || $heartbeat->last_seen->lt($now->copy()->subSeconds(120))) {
            return null;
        }

        return $heartbeat->component_health['firmware_version'] ?? null;
    }

    public static function availableRelease(string $deviceId): ?int
    {
        $release = config('iot.firmware_release');
        if (! config('iot.enabled') || ! FeedingSchedule::isDeviceId($deviceId)
            || $release < 1 || $release > self::MAX_VERSION || ! str_starts_with((string) config('app.url'), 'https://')) {
            return null;
        }

        return Storage::disk('local')->fileExists(self::path($deviceId, $release)) ? $release : null;
    }

    public static function path(string $deviceId, int $version): string
    {
        return "firmware/{$deviceId}/{$version}.bin";
    }

    /** @return array{version: int, size: int, sha256: string} */
    public static function image(string $deviceId, int $release): array
    {
        $path = Storage::disk('local')->path(self::path($deviceId, $release));
        $file = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            throw new InvalidArgumentException('File firmware perangkat tidak dapat dibaca.');
        }

        try {
            $size = fstat($file)['size'] ?? 0;
            if ($size < 256 || $size > self::MAX_IMAGE_BYTES || fread($file, 1) !== "\xe9") {
                throw new InvalidArgumentException('File firmware ESP32 tidak valid atau melebihi kapasitas partisi OTA.');
            }

            rewind($file);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $file);

            return ['version' => $release, 'size' => $size, 'sha256' => hash_final($hash)];
        } finally {
            fclose($file);
        }
    }

    public static function downloadUrl(FeedCommand $command): string
    {
        $relativeUrl = URL::temporarySignedRoute(
            'iot.firmware.download',
            $command->expires_at->addSeconds(FeedCommand::FIRMWARE_RESULT_GRACE_SECONDS),
            ['command' => $command->id],
            absolute: false,
        );
        $url = rtrim((string) config('app.url'), '/').$relativeUrl;
        if (! str_starts_with($url, 'https://') || strlen($url) > 255) {
            throw new RuntimeException('Periksa APP_URL HTTPS untuk unduhan firmware ESP32.');
        }

        return $url;
    }
}
