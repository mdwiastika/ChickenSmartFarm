<?php

namespace App\Services;

use App\Models\Coop;
use App\Models\DeviceStatusLog;
use App\Models\FeedCommand;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class FeederFirmware
{
    public const MAX_VERSION = 2147483647;

    public const MAX_IMAGE_BYTES = 0x140000;

    public static function version(?DeviceStatusLog $heartbeat, CarbonInterface $now): ?int
    {
        if ($heartbeat?->connection_status !== 'online' || $heartbeat->last_seen->lt($now->copy()->subSeconds(120))) {
            return null;
        }

        return $heartbeat->component_health['firmware_version'] ?? null;
    }

    public static function availableRelease(Coop $coop): ?int
    {
        if (! config('iot.enabled') || ! str_starts_with((string) config('app.url'), 'https://')) {
            return null;
        }

        return self::selectedRelease($coop);
    }

    private static function selectedRelease(Coop $coop): ?int
    {
        $release = $coop->firmware_release_version ?? config('iot.firmware_release');
        if (! FeedingSchedule::isDeviceId($coop->node_id) || $release < 1 || $release > self::MAX_VERSION) {
            return null;
        }

        return Storage::disk('local')->fileExists(self::path($coop->node_id, $release)) ? $release : null;
    }

    public static function storeRelease(Coop $coop, int $version, UploadedFile $upload): void
    {
        if (! FeedingSchedule::isDeviceId($coop->node_id) || $version < 1 || $version > self::MAX_VERSION) {
            throw ValidationException::withMessages(['version' => 'Node ID atau versi firmware tidak valid.']);
        }

        $metadata = self::inspectImage($upload->getPathname(), $version);
        DB::transaction(function () use ($coop, $version, $upload, $metadata) {
            $coop = Coop::where('user_id', $coop->user_id)->lockForUpdate()->findOrFail($coop->node_id);
            $disk = Storage::disk('local');
            $path = self::path($coop->node_id, $version);
            $exists = $disk->fileExists($path);
            if ($exists && self::image($coop->node_id, $version) !== $metadata) {
                throw ValidationException::withMessages(['version' => 'Versi ini sudah memiliki firmware yang berbeda. Gunakan nomor versi baru.']);
            }

            if ($exists && $coop->firmware_release_version === $version) {
                return;
            }

            $heartbeat = $coop->deviceStatusLogs()->latest('last_seen')->first();
            $runningVersion = $heartbeat?->component_health['firmware_version'] ?? 0;
            $highestRelease = max($coop->firmware_release_version ?? 0, self::selectedRelease($coop) ?? 0);
            if ($version <= $runningVersion || $version < $highestRelease || (! $exists && $version === $highestRelease)) {
                throw ValidationException::withMessages(['version' => 'Gunakan versi yang lebih baru dari firmware perangkat dan rilis sebelumnya.']);
            }

            if (! $exists) {
                $directory = dirname($path);
                $temporary = $directory.'/.upload-'.Str::uuid();
                try {
                    if ($disk->putFileAs($directory, $upload, basename($temporary), 'private') === false
                        || self::inspectImage($disk->path($temporary), $version) !== $metadata
                        || ! $disk->move($temporary, $path)) {
                        throw new InvalidArgumentException('Firmware gagal disimpan. Silakan coba lagi.');
                    }
                } finally {
                    $disk->delete($temporary);
                }
            }

            $coop->forceFill(['firmware_release_version' => $version])->save();
        });
    }

    public static function path(string $deviceId, int $version): string
    {
        return "firmware/{$deviceId}/{$version}.bin";
    }

    /** @return array{version: int, size: int, sha256: string} */
    public static function image(string $deviceId, int $release): array
    {
        $path = Storage::disk('local')->path(self::path($deviceId, $release));

        return self::inspectImage($path, $release);
    }

    /** @return array{version: int, size: int, sha256: string} */
    private static function inspectImage(string $path, int $release): array
    {
        $file = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            throw new InvalidArgumentException('File firmware perangkat tidak dapat dibaca.');
        }

        try {
            $size = fstat($file)['size'] ?? 0;
            $header = fread($file, 36);
            // ESP32 image magic, chip ID and the application descriptor magic at offset 32.
            if ($size < 256 || $size > self::MAX_IMAGE_BYTES || ! is_string($header) || strlen($header) !== 36
                || $header[0] !== "\xe9" || substr($header, 12, 2) !== "\x00\x00"
                || substr($header, 32, 4) !== "\x32\x54\xcd\xab") {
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
