<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['age_phase', 'thi_level', 'target_feed', 'multiplier', 'description'])]
class FuzzyRule extends Model
{
    use HasFactory;

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age_phase' => 'integer',
            'thi_level' => 'integer',
            'target_feed' => 'integer',
            'multiplier' => 'float',
        ];
    }
}
