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
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the Smart Farming dashboard with real-time metrics and historical data.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $coops = $user->coops()->get();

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

        $selectedCoopId = $request->input('coop', $coops->first()->node_id);
        $selectedCoop = $coops->firstWhere('node_id', $selectedCoopId) ?? $coops->first();
        $sevenDaysAgo = Carbon::now()->subDays(7);

        return Inertia::render('dashboard', [
            'coops' => $coops->map(fn (Coop $coop) => [
                'node_id' => $coop->node_id,
                'coop_name' => $coop->coop_name,
                'population' => $coop->population,
                'start_date' => $coop->start_date->toDateString(),
                'chicken_age_days' => (int) $coop->start_date->diffInDays(now()),
            ]),
            'selectedCoop' => $selectedCoopId,
            'realtimeMetrics' => $this->getRealtimeMetrics($selectedCoopId),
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
            'deviceStatus' => $this->getDeviceStatus($selectedCoopId),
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
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn (SensorLog $log) => $log->created_at->format('Y-m-d H:00'))
            ->map(fn ($group, $hour) => [
                'time' => $hour,
                'temperature' => round($group->avg('temperature'), 1),
                'humidity' => round($group->avg('humidity'), 1),
                'thi_value' => round($group->avg('thi_value'), 1),
                'feed_weight' => round($group->avg('feed_weight_actual'), 1),
            ])
            ->values()
            ->all();
    }

    /**
     * Get the most recent feeding logs.
     *
     * @return array<int, array{id: int, target_feed: float, actual_feed: float, feed_waste: float, status: string, timestamp: string}>
     */
    private function getFeedingLogs(string $coopId, Carbon $since): array
    {
        return FeedingLog::where('coop_id', $coopId)
            ->where('timestamp', '>=', $since)
            ->orderByDesc('timestamp')
            ->limit(50)
            ->get()
            ->map(fn (FeedingLog $log) => [
                'id' => $log->id,
                'target_feed' => $log->target_feed,
                'actual_feed' => $log->actual_feed,
                'feed_waste' => $log->feed_waste,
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
     * @return array{connection_status: string, power_status: string, last_seen: string}|null
     */
    private function getDeviceStatus(string $coopId): ?array
    {
        $latest = DeviceStatusLog::where('coop_id', $coopId)
            ->latest('last_seen')
            ->first();

        if (! $latest) {
            return null;
        }

        return [
            'connection_status' => $latest->connection_status,
            'power_status' => $latest->power_status,
            'last_seen' => $latest->last_seen->toIso8601String(),
        ];
    }

    /**
     * Get recent MQTT messages for the coop's topics.
     *
     * @return array<int, array{id: int, topic: string, payload: string, qos: int, status: string, received_at: string}>
     */
    private function getRecentMqttMessages(string $coopId): array
    {
        return MqttMessage::where('topic', 'like', "%{$coopId}%")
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
