<?php

namespace App\Services;

use App\Models\Coop;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;

class FeederSettings
{
    public const MAX_RANGES = 8;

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

        $rules['close_lead_ranges'] = ['sometimes', 'array', 'list', 'max:'.self::MAX_RANGES];
        $rules['close_lead_ranges.*'] = ['required', 'array:min_grams,lead_grams'];
        $rules['close_lead_ranges.*.min_grams'] = ['required', 'integer', 'between:0,9999'];
        $rules['close_lead_ranges.*.lead_grams'] = ['required', 'integer', 'between:0,30'];

        return Validator::make($data, $rules, [
            'close_lead_ranges.max' => 'Maksimal :max rentang berat.',
            'close_lead_ranges.*.min_grams.between' => 'Batas awal harus 0–9.999 g.',
            'close_lead_ranges.*.lead_grams.between' => 'Kompensasi harus 0–30 g.',
        ])->after(function (ValidatorContract $validator) use ($data): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ((int) $data['servo_open_deg'] - (int) $data['servo_closed_deg'] < 5) {
                $validator->errors()->add('servo_open_deg', 'Sudut buka harus minimal 5° lebih besar dari sudut tutup.');
            }

            $previous = -1;
            foreach ($data['close_lead_ranges'] ?? [] as $index => $range) {
                $minimum = (int) $range['min_grams'];
                if ($minimum <= $previous) {
                    $validator->errors()->add("close_lead_ranges.$index.min_grams", 'Batas awal harus lebih besar dari baris sebelumnya.');
                }
                $previous = $minimum;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, int|list<array{min_grams: int, lead_grams: int}>>
     */
    public static function integers(array $validated): array
    {
        $settings = array_map(intval(...), array_intersect_key($validated, self::LIMITS));
        // An empty profile must still match the original fixed-mode settings revision.
        if (! empty($validated['close_lead_ranges'])) {
            $settings['close_lead_ranges'] = array_map(fn (array $range): array => [
                'min_grams' => (int) $range['min_grams'],
                'lead_grams' => (int) $range['lead_grams'],
            ], $validated['close_lead_ranges']);
        }

        return $settings;
    }

    public static function recentlyReported(Coop $coop, CarbonInterface $now): bool
    {
        return ($coop->device_settings['reported_at'] ?? 0) >= $now->getTimestamp() - 120;
    }
}
