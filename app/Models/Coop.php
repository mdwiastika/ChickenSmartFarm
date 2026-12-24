<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\CoopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['node_id', 'user_id', 'coop_name', 'population', 'start_date'])]
class Coop extends Model
{
    /** @use HasFactory<CoopFactory> */
    use HasFactory;

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'node_id';

    /**
     * Indicates if the IDs are auto-incrementing.
     */
    public $incrementing = false;

    /**
     * The data type of the primary key.
     */
    protected $keyType = 'string';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'population' => 'integer',
            'device_settings' => 'array',
            'firmware_release_version' => 'integer',
        ];
    }

    public function ageOn(CarbonInterface $date): int
    {
        $started = CarbonImmutable::parse($this->start_date->toDateString(), $date->getTimezone());

        return (int) $started->diffInDays($date->copy()->startOfDay(), false) + 1;
    }

    /**
     * Get the user that owns the coop.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the sensor logs for the coop.
     *
     * @return HasMany<SensorLog, $this>
     */
    public function sensorLogs(): HasMany
    {
        return $this->hasMany(SensorLog::class, 'coop_id');
    }

    /**
     * Get the actuation logs for the coop.
     *
     * @return HasMany<ActuationLog, $this>
     */
    public function actuationLogs(): HasMany
    {
        return $this->hasMany(ActuationLog::class, 'coop_id');
    }

    /**
     * Get the feeding logs for the coop.
     *
     * @return HasMany<FeedingLog, $this>
     */
    public function feedingLogs(): HasMany
    {
        return $this->hasMany(FeedingLog::class, 'coop_id');
    }

    /**
     * Get the device status logs for the coop.
     *
     * @return HasMany<DeviceStatusLog, $this>
     */
    public function deviceStatusLogs(): HasMany
    {
        return $this->hasMany(DeviceStatusLog::class, 'coop_id');
    }

    /**
     * Get the daily performances for the coop.
     *
     * @return HasMany<DailyPerformance, $this>
     */
    public function dailyPerformances(): HasMany
    {
        return $this->hasMany(DailyPerformance::class, 'coop_id');
    }
}
