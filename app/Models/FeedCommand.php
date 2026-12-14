<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['coop_id', 'scheduled_at', 'expires_at', 'target_grams', 'status', 'prediction', 'result'])]
class FeedCommand extends Model
{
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
}
