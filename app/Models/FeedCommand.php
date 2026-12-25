<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['coop_id', 'operation', 'scheduled_at', 'expires_at', 'target_grams', 'status', 'prediction', 'parameters', 'result', 'timing'])]
class FeedCommand extends Model
{
    public const FEED = 'feed';

    public const TARE = 'tare';

    public const SETTINGS = 'settings';

    public const FIRMWARE = 'firmware';

    public const FEED_RESULT_GRACE_SECONDS = 65;

    public const FIRMWARE_COMMAND_TIMEOUT_SECONDS = 30;

    public const FIRMWARE_RESULT_GRACE_SECONDS = 420;

    public const ACTIVE_STATUSES = ['queued', 'dispatching', 'sent', 'accepted'];

    protected $attributes = ['operation' => self::FEED];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'target_grams' => 'float',
            'prediction' => 'array',
            'parameters' => 'array',
            'result' => 'array',
            'timing' => 'array',
        ];
    }

    public function getDisplayStatusAttribute(): string
    {
        $grace = match ($this->operation) {
            self::TARE, self::SETTINGS => 3,
            self::FIRMWARE => self::FIRMWARE_RESULT_GRACE_SECONDS,
            default => null,
        };
        if ($grace !== null
            && in_array($this->status, self::ACTIVE_STATUSES, true)
            && $this->expires_at->addSeconds($grace)->isPast()) {
            return 'unconfirmed';
        }

        return $this->status;
    }
}
