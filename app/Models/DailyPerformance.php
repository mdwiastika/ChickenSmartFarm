<?php

namespace App\Models;

use Database\Factories\DailyPerformanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coop_id', 'date', 'total_feed', 'average_weight', 'fcr', 'mortality'])]
class DailyPerformance extends Model
{
    /** @use HasFactory<DailyPerformanceFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'daily_performance';

    /**
     * Indicates if the model should be timestamped.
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
            'date' => 'date',
            'total_feed' => 'float',
            'average_weight' => 'float',
            'fcr' => 'float',
            'mortality' => 'float',
        ];
    }

    /**
     * Get the coop that owns the daily performance record.
     *
     * @return BelongsTo<Coop, $this>
     */
    public function coop(): BelongsTo
    {
        return $this->belongsTo(Coop::class, 'coop_id');
    }
}
