<?php

namespace Database\Seeders;

use App\Models\FuzzyRule;
use Illuminate\Database\Seeder;

class FuzzyRuleSeeder extends Seeder
{
    /**
     * Seed the fuzzy_rules table with 24 rules (6 age phases x 4 THI levels).
     *
     * Age phases:
     *   1 = Starter 1 (1-7 hari), Base: 15g
     *   2 = Starter 2 (8-14 hari), Base: 30g
     *   3 = Finisher 1 (15-21 hari), Base: 55g
     *   4 = Finisher 2 (22-28 hari), Base: 85g
     *   5 = Finisher 3 (29-35 hari), Base: 130g
     *   6 = Finisher 4 (>35 hari), Base: 150g
     *
     * THI levels:
     *   1 = Comfort (Nyaman), Mult: 1.00
     *   2 = Mild Stress (Waspada), Mult: 0.95 (-5%)
     *   3 = Moderate Stress (Bahaya), Mult: 0.85 (-15%)
     *   4 = Severe Stress (Sangat Bahaya), Mult: 0.70 (-30%)
     */
    public function run(): void
    {
        // Clear existing rules to prevent duplicates
        FuzzyRule::query()->delete();

        $phases = [
            1 => ['name' => 'Starter 1 (1-7 hari)', 'base' => 15],
            2 => ['name' => 'Starter 2 (8-14 hari)', 'base' => 30],
            3 => ['name' => 'Finisher 1 (15-21 hari)', 'base' => 55],
            4 => ['name' => 'Finisher 2 (22-28 hari)', 'base' => 85],
            5 => ['name' => 'Finisher 3 (29-35 hari)', 'base' => 130],
            6 => ['name' => 'Finisher 4 (>35 hari)', 'base' => 150],
        ];

        $thiLevels = [
            1 => ['name' => 'Nyaman', 'mult' => 1.00, 'desc' => 'pakan standar normal'],
            2 => ['name' => 'Waspada', 'mult' => 0.95, 'desc' => 'pakan dikurangi 5% karena stress panas ringan'],
            3 => ['name' => 'Bahaya', 'mult' => 0.85, 'desc' => 'pakan dikurangi 15% karena stress panas sedang'],
            4 => ['name' => 'Sangat Bahaya', 'mult' => 0.70, 'desc' => 'pakan dikurangi 30% untuk menghindari kematian akibat panas ekstrem'],
        ];

        $rules = [];

        foreach ($phases as $phaseNum => $phaseInfo) {
            foreach ($thiLevels as $thiNum => $thiInfo) {
                $targetFeed = (int) round($phaseInfo['base'] * $thiInfo['mult']);
                $rules[] = [
                    'age_phase' => $phaseNum,
                    'thi_level' => $thiNum,
                    'target_feed' => $targetFeed,
                    'multiplier' => $thiInfo['mult'],
                    'description' => "{$phaseInfo['name']}, THI {$thiInfo['name']}. Target pakan {$targetFeed}g/ekor ({$thiInfo['desc']}).",
                ];
            }
        }

        foreach ($rules as $rule) {
            FuzzyRule::create($rule);
        }
    }
}
