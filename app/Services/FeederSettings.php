<?php

namespace App\Services;

use App\Models\Coop;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;

class FeederSettings
{
    private const LIMITS = [
        'servo_open_deg' => [5, 180],
        'servo_closed_deg' => [0, 175],
        'close_lead_grams' => [0, 30],
        'tolerance_grams' => [1, 10],
        'max_open_seconds' => [5, 60],
    ];

    /** @param array<string, mixed> $data */
    public static function validator(array $data): ValidatorContract
    {
        $rules = array_map(fn (array $limit): array => ['required', 'integer', 'between:'.implode(',', $limit)], self::LIMITS);

        return Validator::make($data, $rules)->after(function (ValidatorContract $validator) use ($data): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ((int) $data['servo_open_deg'] - (int) $data['servo_closed_deg'] < 5) {
                $validator->errors()->add('servo_open_deg', 'Sudut buka harus minimal 5° lebih besar dari sudut tutup.');
            }
        });
    }

    /**
     * @param  array<string, int|string>  $validated
     * @return array<string, int>
     */
    public static function integers(array $validated): array
    {
        return array_map(intval(...), array_intersect_key($validated, self::LIMITS));
    }

    public static function recentlyReported(Coop $coop, CarbonInterface $now): bool
    {
        return ($coop->device_settings['reported_at'] ?? 0) >= $now->getTimestamp() - 120;
    }
}
