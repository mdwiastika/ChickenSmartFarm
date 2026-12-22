<?php

namespace App\Models;

use Database\Factories\DeviceStatusLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coop_id', 'node_id', 'connection_status', 'power_status', 'last_seen', 'component_health'])]
class DeviceStatusLog extends Model
{
    /** @use HasFactory<DeviceStatusLogFactory> */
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
            'last_seen' => 'datetime',
            'component_health' => 'array',
        ];
    }

    /**
     * Get the coop that owns the device status log.
     *
     * @return BelongsTo<Coop, $this>
     */
    public function coop(): BelongsTo
    {
        return $this->belongsTo(Coop::class, 'coop_id');
    }
}
