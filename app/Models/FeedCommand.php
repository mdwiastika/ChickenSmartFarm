<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['coop_id', 'operation', 'scheduled_at', 'expires_at', 'target_grams', 'status', 'prediction', 'result'])]
class FeedCommand extends Model
{
    public const FEED = 'feed';

    public const TARE = 'tare';

    public const ACTIVE_STATUSES = ['queued', 'dispatching', 'sent', 'accepted'];

    protected $attributes = ['operation' => self::FEED];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'target_grams' => 'float',
            'prediction' => 'array',
            'result' => 'array',
        ];
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->operation === self::TARE
            && in_array($this->status, self::ACTIVE_STATUSES, true)
            && $this->expires_at->addSeconds(3)->isPast()) {
            return 'unconfirmed';
        }

        return $this->status;
    }
}
