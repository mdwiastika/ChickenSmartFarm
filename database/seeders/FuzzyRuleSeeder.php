<?php

namespace Database\Seeders;

use App\Models\FuzzyRule;
use App\Services\FeedingModel;
use Illuminate\Database\Seeder;

class FuzzyRuleSeeder extends Seeder
{
    public function run(FeedingModel $model): void
    {
        foreach ($model->referenceRules() as $rule) {
            FuzzyRule::firstOrCreate([
                'age_phase' => $rule['age_phase'],
                'thi_level' => $rule['thi_level'],
            ], $rule);
        }
    }
}
