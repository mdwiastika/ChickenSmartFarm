<?php

namespace App\Models;

use Database\Factories\MqttMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['topic', 'payload', 'qos', 'status', 'received_at', 'received_at_ms'])]
class MqttMessage extends Model
{
    /** @use HasFactory<MqttMessageFactory> */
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
            'qos' => 'integer',
            'received_at' => 'datetime',
            'received_at_ms' => 'integer',
        ];
    }
}
