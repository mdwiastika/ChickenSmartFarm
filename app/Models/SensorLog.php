<?php

namespace App\Models;

use Database\Factories\SensorLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coop_id', 'temperature', 'humidity', 'thi_value', 'feed_weight_actual'])]
class SensorLog extends Model
{
    /** @use HasFactory<SensorLogFactory> */
    use HasFactory;

    /**
     * Indicates that the model does not have an "updated_at" timestamp.
     */
    const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'temperature' => 'float',
            'humidity' => 'float',
            'thi_value' => 'float',
            'feed_weight_actual' => 'float',
            'received_at_ms' => 'integer',
            'sampled_at_ms' => 'integer',
            'sampled_uptime_ms' => 'integer',
        ];
    }

    /**
     * Get the coop that owns the sensor log.
     *
     * @return BelongsTo<Coop, $this>
     */
    public function coop(): BelongsTo
    {
        return $this->belongsTo(Coop::class, 'coop_id');
    }
}
