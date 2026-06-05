<?php

namespace Database\Seeders;

use App\Models\FuzzyRule;
use Illuminate\Database\Seeder;

class FuzzyRuleSeeder extends Seeder
{
    /**
     * Seed the fuzzy_rules table with base rules.
     *
     * Age phases: 1=Starter(0-7d), 2=Starter(8-14d), 3=Grower(15-21d),
     *             4=Grower(22-28d), 5=Finisher(29-35d), 6=Finisher(36-42d)
     * THI levels: 1=Comfort, 2=Mild Stress, 3=Moderate Stress, 4=Severe Stress
     */
    public function run(): void
    {
        $rules = [
            [
                'age_phase' => 1,
                'thi_level' => 1,
                'target_feed' => 15,
                'multiplier' => 1.0,
                'description' => 'Starter awal (0-7 hari), THI nyaman: pakan standar 15g/ekor. Suhu ideal 30-33°C, ayam makan normal.',
            ],
            [
                'age_phase' => 2,
                'thi_level' => 2,
                'target_feed' => 28,
                'multiplier' => 0.95,
                'description' => 'Starter akhir (8-14 hari), THI mild stress: pakan dikurangi 5% dari 30g menjadi ~28g/ekor. Stress ringan menurunkan nafsu makan sedikit.',
            ],
            [
                'age_phase' => 3,
                'thi_level' => 1,
                'target_feed' => 55,
                'multiplier' => 1.0,
                'description' => 'Grower awal (15-21 hari), THI nyaman: pakan standar 55g/ekor. Pertumbuhan optimal pada suhu 24-27°C.',
            ],
            [
                'age_phase' => 5,
                'thi_level' => 3,
                'target_feed' => 110,
                'multiplier' => 0.85,
                'description' => 'Finisher awal (29-35 hari), THI moderate stress: pakan dikurangi 15% dari 130g menjadi ~110g/ekor. Heat stress menurunkan konsumsi signifikan.',
            ],
            [
                'age_phase' => 6,
                'thi_level' => 4,
                'target_feed' => 100,
                'multiplier' => 0.70,
                'description' => 'Finisher akhir (36-42 hari), THI severe stress: pakan dikurangi 30% dari 145g menjadi ~100g/ekor. Panas ekstrem, risiko kematian tinggi.',
            ],
        ];

        foreach ($rules as $rule) {
            FuzzyRule::create($rule);
        }
    }
}
