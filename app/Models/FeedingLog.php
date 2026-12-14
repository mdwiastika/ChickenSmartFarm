<?php

namespace App\Models;

use Database\Factories\FeedingLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'coop_id', 'target_feed', 'actual_feed', 'feed_waste', 'status', 'timestamp',
    'opening_feed_grams', 'leftover_feed_grams', 'discarded_feed_grams',
])]
class FeedingLog extends Model
{
    /** @use HasFactory<FeedingLogFactory> */
    use HasFactory;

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
            'target_feed' => 'float',
            'actual_feed' => 'float',
            'feed_waste' => 'float',
            'opening_feed_grams' => 'float',
            'leftover_feed_grams' => 'float',
            'discarded_feed_grams' => 'float',
            'timestamp' => 'datetime',
        ];
    }

    public function dispensedGrams(): ?float
    {
        return $this->actual_feed === null ? null : round($this->actual_feed * 1000, 1);
    }

    public function consumedGrams(): ?float
    {
        $dispensed = $this->dispensedGrams();
        if ($dispensed === null || $this->leftover_feed_grams === null) {
            return null;
        }

        return round($dispensed + $this->opening_feed_grams - $this->leftover_feed_grams - $this->discarded_feed_grams, 1);
    }

    /**
     * Get the coop that owns the feeding log.
     *
     * @return BelongsTo<Coop, $this>
     */
    public function coop(): BelongsTo
    {
        return $this->belongsTo(Coop::class, 'coop_id');
    }
}
