<?php

namespace App\Services;

use InvalidArgumentException;

class FeedingModel
{
    private array $model;

    public function __construct()
    {
        $this->model = json_decode(
            file_get_contents(__DIR__.'/../../resources/models/cobb500-sugeno.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public static function thi(float $temperature, float $humidity): float
    {
        return 0.8 * $temperature + ($humidity / 100) * ($temperature - 14.4) + 46.4;
    }

    /** @return list<array{age_phase: int, thi_level: int, multiplier: float, target_feed: int, description: string}> */
    public function referenceRules(): array
    {
        $levels = [1 => 'Normal', 'Potensi stres', 'Stres', 'Stres ekstrem'];

        return array_map(function (array $rule) use ($levels) {
            [$phase, $level, $multiplier] = $rule;
            $day = $phase * 7;
            $target = (int) round($this->model['baseline'][$day] * $multiplier);

            return [
                'age_phase' => $phase,
                'thi_level' => $level,
                'multiplier' => $multiplier,
                'target_feed' => $target,
                'description' => "Fase {$phase}, {$levels[$level]}. Acuan hari {$day} sebesar {$target} g/ekor/hari.",
            ];
        }, $this->model['rules']);
    }

    /** @return array{grams_per_bird: float, thi: float, version: string} */
    public function predict(int $age, float $temperature, float $humidity): array
    {
        if (! isset($this->model['baseline'][$age]) || ! is_finite($temperature) || ! is_finite($humidity) || $humidity < 0 || $humidity > 100) {
            throw new InvalidArgumentException('Umur harus 1–42 hari, suhu harus valid, dan RH harus 0–100%.');
        }

        $thi = self::thi($temperature, $humidity);
        $ageWeights = $this->memberships($age, $this->model['age_memberships']);
        $deviationWeights = [];
        foreach ($this->model['optimal_temperature'] as $phase => $optimalTemperature) {
            $deviation = $thi - self::thi($optimalTemperature, $humidity);
            $deviationWeights[$phase] = $this->memberships($deviation, $this->model['deviation_memberships']);
        }

        $weightedSum = 0;
        $weightTotal = 0;
        foreach ($this->model['rules'] as [$phase, $level, $multiplier]) {
            $weight = min(
                $ageWeights[$this->model['phase_keys'][$phase - 1]],
                $deviationWeights[$phase][$this->model['level_keys'][$level - 1]],
            );
            $weightedSum += $weight * $multiplier;
            $weightTotal += $weight;
        }

        if ($weightTotal <= 0) {
            throw new InvalidArgumentException('Tidak terdapat aturan fuzzy aktif.');
        }

        return [
            'grams_per_bird' => (float) sprintf('%.1F', $this->model['baseline'][$age] * ($weightedSum / $weightTotal)),
            'thi' => $thi,
            'version' => $this->model['version'],
        ];
    }

    /** @return array<string, float> */
    private function memberships(float $value, array $shapes): array
    {
        return array_map(static function (array $shape) use ($value): float {
            if ($shape[0] === 'tri') {
                [, $left, $peak, $right] = $shape;

                return max(0, min(($value - $left) / ($peak - $left), ($right - $value) / ($right - $peak)));
            }

            [, $left, $plateauStart, $plateauEnd, $right] = $shape;
            if ($value >= $plateauStart && $value <= $plateauEnd) {
                return 1;
            }
            if ($value <= $left || $value >= $right) {
                return 0;
            }

            return $value < $plateauStart
                ? ($value - $left) / ($plateauStart - $left)
                : ($right - $value) / ($right - $plateauEnd);
        }, $shapes);
    }
}
