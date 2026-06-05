<?php

namespace App\Models;

use Database\Factories\ActuationLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coop_id', 'fuzzy_target_g', 'servo_status'])]
class ActuationLog extends Model
{
    /** @use HasFactory<ActuationLogFactory> */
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
            'fuzzy_target_g' => 'float',
        ];
    }

    /**
     * Get the coop that owns the actuation log.
     *
     * @return BelongsTo<Coop, $this>
     */
    public function coop(): BelongsTo
    {
        return $this->belongsTo(Coop::class, 'coop_id');
    }
}
