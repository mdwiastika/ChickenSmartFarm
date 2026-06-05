<?php

namespace App\Models;

use Database\Factories\FeedingLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coop_id', 'target_feed', 'actual_feed', 'feed_waste', 'status', 'timestamp'])]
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
            'timestamp' => 'datetime',
        ];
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
