<?php

namespace App\Http\Controllers;

use App\Models\Coop;
use App\Models\DailyPerformance;
use App\Models\DeviceStatusLog;
use App\Models\FeedingLog;
use App\Models\MqttMessage;
use App\Models\SensorLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;

class DashboardController extends Controller
{
    /**
     * Display the Smart Farming dashboard with real-time metrics and historical data.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $coops = $user->coops()->orderBy('created_at')->orderBy('node_id')->get();

        if ($coops->isEmpty()) {
            return Inertia::render('dashboard', [
                'coops' => [],
                'selectedCoop' => null,
                'realtimeMetrics' => null,
                'sensorHistory' => [],
                'feedingLogs' => [],
                'dailyPerformance' => [],
                'deviceStatus' => null,
                'recentMqttMessages' => [],
            ]);
        }

        $cookieName = 'dashboard_coop_'.$user->getAuthIdentifier();
        $requestedCoop = $coops->firstWhere('node_id', '===', $request->query('coop'));
        $rememberedCoop = $coops->firstWhere('node_id', '===', $request->cookie($cookieName));
        $selectedCoop = $requestedCoop ?? $rememberedCoop ?? $coops->first();
        $selectedCoopId = $selectedCoop->node_id;
        if ($requestedCoop && $requestedCoop->node_id !== $rememberedCoop?->node_id && ! $request->hasHeader(Header::PARTIAL_COMPONENT)) {
            Cookie::queue(Cookie::forever($cookieName, $selectedCoopId));
        }

        $sevenDaysAgo = Carbon::now()->subDays(7);

        return Inertia::render('dashboard', [
            'coops' => $coops->map(fn (Coop $coop) => [
                'node_id' => $coop->node_id,
                'coop_name' => $coop->coop_name,
                'population' => $coop->population,
                'start_date' => $coop->start_date->toDateString(),
                'chicken_age_days' => max(0, $coop->ageOn(now(config('iot.timezone')))),
            ]),
            'selectedCoop' => $selectedCoopId,
            'realtimeMetrics' => fn () => $this->getRealtimeMetrics($selectedCoopId),
            'sensorHistory' => Inertia::defer(
                fn () => $this->getSensorHistory($selectedCoopId, $sevenDaysAgo),
                'charts',
            ),
            'feedingLogs' => Inertia::defer(
                fn () => $this->getFeedingLogs($selectedCoopId, $sevenDaysAgo),
                'tables',
            ),
            'dailyPerformance' => Inertia::defer(
                fn () => $this->getDailyPerformance($selectedCoopId, $sevenDaysAgo),
                'charts',
            ),
            'deviceStatus' => fn () => $this->getDeviceStatus($selectedCoopId),
            'recentMqttMessages' => Inertia::defer(
                fn () => $this->getRecentMqttMessages($selectedCoopId),
                'tables',
            ),
        ]);
    }

    /**
     * Get the latest sensor reading and FCR for real-time display.
     *
     * @return array{temperature: float, humidity: float, thi_value: float, feed_weight_actual: float, fcr: float|null, recorded_at: string|null}|null
     */
    private function getRealtimeMetrics(string $coopId): ?array
    {
        $latestSensor = SensorLog::where('coop_id', $coopId)
            ->latest('created_at')
            ->first();

        if (! $latestSensor) {
            return null;
        }

        $latestPerformance = DailyPerformance::where('coop_id', $coopId)
            ->latest('date')
            ->first();

        return [
            'temperature' => $latestSensor->temperature,
            'humidity' => $latestSensor->humidity,
            'thi_value' => $latestSensor->thi_value,
            'feed_weight_actual' => $latestSensor->feed_weight_actual,
            'fcr' => $latestPerformance?->fcr,
            'average_weight' => $latestPerformance?->average_weight,
            'mortality' => $latestPerformance?->mortality,
            'recorded_at' => $latestSensor->created_at?->toIso8601String(),
        ];
    }

    /**
     * Get hourly-aggregated sensor history for the past 7 days.
     *
     * @return array<int, array{time: string, temperature: float, humidity: float, thi_value: float, feed_weight: float}>
     */
    private function getSensorHistory(string $coopId, Carbon $since): array
    {
        return SensorLog::where('coop_id', $coopId)
            ->where('created_at', '>=', $since)
            ->selectRaw("date_trunc('hour', created_at) as hour, avg(temperature) as temperature, avg(humidity) as humidity, avg(thi_value) as thi_value, avg(feed_weight_actual) as feed_weight_actual")
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->map(fn (SensorLog $log) => [
                'time' => Carbon::parse($log->hour, 'UTC')->setTimezone(config('iot.timezone'))->format('Y-m-d H:00'),
                'temperature' => round($log->temperature, 1),
                'humidity' => round($log->humidity, 1),
                'thi_value' => round($log->thi_value, 1),
                'feed_weight' => $log->feed_weight_actual === null ? null : round($log->feed_weight_actual, 1),
            ])
            ->values()
            ->all();
    }

    /**
     * Get the most recent feeding logs.
     *
     * @return array<int, array{id: int, target_feed: float, dispensed_grams: float|null, opening_feed_grams: float|null, leftover_feed_grams: float|null, discarded_feed_grams: float|null, consumed_grams: float|null, measurement_url: string, status: string, timestamp: string}>
     */
    private function getFeedingLogs(string $coopId, Carbon $since): array
    {
        return FeedingLog::where('coop_id', $coopId)
            ->where('timestamp', '>=', $since)
            ->orderByDesc('timestamp')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (FeedingLog $log) => [
                'id' => $log->id,
                'target_feed' => $log->target_feed,
                'dispensed_grams' => $log->dispensedGrams(),
                'opening_feed_grams' => $log->opening_feed_grams,
                'leftover_feed_grams' => $log->leftover_feed_grams,
                'discarded_feed_grams' => $log->discarded_feed_grams,
                'consumed_grams' => $log->consumedGrams(),
                'measurement_url' => route('feeding-logs.measurement.update', $log, absolute: false),
                'status' => $log->status,
                'timestamp' => $log->timestamp->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Get daily performance data for chart visualization.
     *
     * @return array<int, array{date: string, total_feed: float, average_weight: float, fcr: float, mortality: float}>
     */
    private function getDailyPerformance(string $coopId, Carbon $since): array
    {
        return DailyPerformance::where('coop_id', $coopId)
            ->where('date', '>=', $since->toDateString())
            ->orderBy('date')
            ->get()
            ->map(fn (DailyPerformance $perf) => [
                'date' => $perf->date->format('d M'),
                'total_feed' => $perf->total_feed,
                'average_weight' => $perf->average_weight,
                'fcr' => $perf->fcr,
                'mortality' => $perf->mortality,
            ])
            ->all();
    }

    /**
     * Get the latest device status for the coop.
     *
     * @return array{connection_status: string, power_status: string, last_seen: string, components: array{sht31: string, load_cell: string, servo_pwm: string}|null}|null
     */
    private function getDeviceStatus(string $coopId): ?array
    {
        $latest = DeviceStatusLog::where('coop_id', $coopId)
            ->latest('last_seen')
            ->first();

        if (! $latest) {
            return null;
        }

        $stale = $latest->last_seen->lt(now()->subMinutes(2));

        return [
            'connection_status' => $stale ? 'offline' : $latest->connection_status,
            'power_status' => $stale ? 'unknown' : $latest->power_status,
            'last_seen' => $latest->last_seen->toIso8601String(),
            'components' => ! $stale && $latest->connection_status === 'online' ? $latest->component_health : null,
        ];
    }

    /**
     * Get recent MQTT messages for the coop's topics.
     *
     * @return array<int, array{id: int, topic: string, payload: string, qos: int, status: string, received_at: string}>
     */
    private function getRecentMqttMessages(string $coopId): array
    {
        return MqttMessage::whereIn('topic', [
            "smartfarm/devices/{$coopId}/telemetry",
            "smartfarm/devices/{$coopId}/command",
            "smartfarm/devices/{$coopId}/ack",
            "smartfarm/devices/{$coopId}/heartbeat",
            "farm/sensor/{$coopId}/data",
            "farm/actuator/{$coopId}/command",
            "farm/actuator/{$coopId}/status",
            "farm/device/{$coopId}/heartbeat",
        ])
            ->orderByDesc('received_at')
            ->limit(20)
            ->get()
            ->map(fn (MqttMessage $msg) => [
                'id' => $msg->id,
                'topic' => $msg->topic,
                'payload' => $msg->payload,
                'qos' => $msg->qos,
                'status' => $msg->status,
                'received_at' => $msg->received_at->toIso8601String(),
            ])
            ->all();
    }
}
