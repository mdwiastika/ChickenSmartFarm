<?php

namespace Database\Seeders;

use App\Models\ActuationLog;
use App\Models\Coop;
use App\Models\DailyPerformance;
use App\Models\DeviceStatusLog;
use App\Models\FeedingLog;
use App\Models\MqttMessage;
use App\Models\SensorLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SmartFarmingSeeder extends Seeder
{
    /**
     * Seed realistic time-series data for 7 days.
     *
     * Data is correlated:
     * - High THI → reduced feed intake, more waste, FCR degrades
     * - Morning/evening = cooler temps, midday = hotter
     * - Feed weight decreases throughout the day as chickens eat
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'farmer@smartfarm.id'],
            [
                'name' => 'Pak Budi Santoso',
                'password' => bcrypt('password'),
                'email_verified_at' => now(),
            ]
        );

        $coops = [
            [
                'node_id' => 'A4:CF:12:8B:3E:01',
                'user_id' => $user->id,
                'coop_name' => 'Kandang A1 - Broiler Utara',
                'population' => 1200,
                'start_date' => Carbon::now()->subDays(28)->toDateString(),
            ],
            [
                'node_id' => 'A4:CF:12:8B:3E:02',
                'user_id' => $user->id,
                'coop_name' => 'Kandang B2 - Broiler Selatan',
                'population' => 800,
                'start_date' => Carbon::now()->subDays(14)->toDateString(),
            ],
        ];

        foreach ($coops as $coopData) {
            Coop::firstOrCreate(['node_id' => $coopData['node_id']], $coopData);
        }

        $now = Carbon::now();
        $startDate = $now->copy()->subDays(7)->startOfDay();

        foreach ($coops as $coopData) {
            $nodeId = $coopData['node_id'];
            $startDateCoop = Carbon::parse($coopData['start_date']);
            $population = $coopData['population'];

            $this->seedSensorAndActuationLogs($nodeId, $startDate, $now, $startDateCoop, $population);
            $this->seedFeedingLogs($nodeId, $startDate, $now, $startDateCoop, $population);
            $this->seedDailyPerformance($nodeId, $startDate, $now, $startDateCoop, $population);
            $this->seedDeviceStatusLogs($nodeId, $startDate, $now);
            $this->seedMqttMessages($nodeId, $startDate, $now);
        }
    }

    /**
     * Generate sensor and actuation logs every 30 minutes with realistic
     * diurnal temperature cycles and correlated THI values.
     */
    private function seedSensorAndActuationLogs(
        string $coopId,
        Carbon $start,
        Carbon $end,
        Carbon $startDateCoop,
        int $population,
    ): void {
        $sensorBatch = [];
        $actuationBatch = [];
        $current = $start->copy();

        while ($current->lte($end)) {
            $hour = $current->hour;
            $dayOfYear = $current->dayOfYear;

            // Diurnal temperature cycle: cooler at night, hot midday
            $baseTemp = 28.0;
            $tempAmplitude = 5.0;
            $tempOffset = sin(($hour - 6) * M_PI / 12);
            $temperature = $baseTemp + ($tempAmplitude * $tempOffset) + fake()->randomFloat(1, -1.0, 1.0);
            $temperature = max(22.0, min(38.0, $temperature));

            // Humidity inversely correlated with temperature
            $baseHumidity = 72.0;
            $humidity = $baseHumidity - (($temperature - 28) * 2.5) + fake()->randomFloat(1, -3.0, 3.0);
            $humidity = max(45.0, min(95.0, $humidity));

            // THI = Temperature-Humidity Index for poultry
            $thi = (1.8 * $temperature + 32) - ((0.55 - 0.0055 * $humidity) * (1.8 * $temperature - 26));
            $thi = round($thi, 2);

            // Feed weight: starts full in morning, depletes through day
            $ageInDays = $startDateCoop->diffInDays($current);
            $baseFeedPerBird = $this->getBaseFeedForAge($ageInDays);
            $totalBaseFeed = ($baseFeedPerBird * $population) / 1000; // kg

            // Feed depletes 0-80% through the day depending on hour
            $depletionFactor = $hour < 6 ? 0.0 : min(0.85, ($hour - 6) / 18.0 * 0.85);

            // Heat stress reduces consumption
            $heatStressFactor = $thi > 78 ? 0.85 : ($thi > 74 ? 0.92 : 1.0);
            $feedWeightActual = $totalBaseFeed * (1 - $depletionFactor) * $heatStressFactor;
            $feedWeightActual = round(max(5.0, $feedWeightActual + fake()->randomFloat(1, -2.0, 2.0)), 2);

            $sensorBatch[] = [
                'coop_id' => $coopId,
                'temperature' => round($temperature, 2),
                'humidity' => round($humidity, 2),
                'thi_value' => $thi,
                'feed_weight_actual' => $feedWeightActual,
                'created_at' => $current->copy()->toDateTimeString(),
            ];

            // Actuation: servo opens when feed is low, fuzzy logic target based on age/THI
            $fuzzyTarget = round($baseFeedPerBird * $heatStressFactor, 2);
            $servoStatus = $feedWeightActual < ($totalBaseFeed * 0.3) ? 'Terbuka' : 'Tertutup';

            $actuationBatch[] = [
                'coop_id' => $coopId,
                'fuzzy_target_g' => $fuzzyTarget,
                'servo_status' => $servoStatus,
                'created_at' => $current->copy()->toDateTimeString(),
            ];

            $current->addMinutes(30);
        }

        // Bulk insert in chunks
        foreach (array_chunk($sensorBatch, 200) as $chunk) {
            SensorLog::insert($chunk);
        }

        foreach (array_chunk($actuationBatch, 200) as $chunk) {
            ActuationLog::insert($chunk);
        }
    }

    /**
     * Generate feeding logs 3x daily (06:00, 12:00, 18:00) with realistic
     * correlation to environmental conditions.
     */
    private function seedFeedingLogs(
        string $coopId,
        Carbon $start,
        Carbon $end,
        Carbon $startDateCoop,
        int $population,
    ): void {
        $batch = [];
        $current = $start->copy();

        while ($current->lte($end)) {
            $feedTimes = [6, 12, 18]; // 3x feeding schedule

            foreach ($feedTimes as $feedHour) {
                $feedTime = $current->copy()->setHour($feedHour)->setMinute(0)->setSecond(0);

                if ($feedTime->gt($end)) {
                    continue;
                }

                $ageInDays = $startDateCoop->diffInDays($feedTime);
                $baseFeedPerBird = $this->getBaseFeedForAge($ageInDays);
                $targetFeed = round(($baseFeedPerBird * $population) / (1000 * 3), 2); // kg per session (÷3 sessions)

                // Midday feeding often lower due to heat
                $heatFactor = $feedHour === 12 ? fake()->randomFloat(2, 0.82, 0.95) : fake()->randomFloat(2, 0.90, 1.0);
                $actualFeed = round($targetFeed * $heatFactor, 2);
                $feedWaste = round(max(0, $targetFeed - $actualFeed), 2);

                $status = match (true) {
                    $actualFeed >= $targetFeed * 0.95 => 'Completed',
                    $actualFeed >= $targetFeed * 0.75 => 'Partial',
                    default => 'Gagal',
                };

                $batch[] = [
                    'coop_id' => $coopId,
                    'target_feed' => $targetFeed,
                    'actual_feed' => $actualFeed,
                    'feed_waste' => $feedWaste,
                    'status' => $status,
                    'timestamp' => $feedTime->toDateTimeString(),
                ];
            }

            $current->addDay();
        }

        FeedingLog::insert($batch);
    }

    /**
     * Generate daily performance metrics with logical FCR progression.
     */
    private function seedDailyPerformance(
        string $coopId,
        Carbon $start,
        Carbon $end,
        Carbon $startDateCoop,
        int $population,
    ): void {
        $batch = [];
        $current = $start->copy();
        $cumulativeMortality = 0.0;

        while ($current->lte($end)) {
            $ageInDays = $startDateCoop->diffInDays($current);
            $baseFeedPerBird = $this->getBaseFeedForAge($ageInDays);
            $totalFeed = round(($baseFeedPerBird * $population) / 1000, 2); // kg

            // Average weight follows standard broiler growth curve
            $averageWeight = $this->getExpectedWeight($ageInDays) + fake()->randomFloat(2, -0.05, 0.05);
            $averageWeight = round(max(0.04, $averageWeight), 3);

            // FCR = cumulative feed / body weight (improves then degrades with age)
            $fcr = $averageWeight > 0 ? round(($totalFeed / $population) / $averageWeight, 3) : 0;
            $fcr = max(1.0, min(2.5, $fcr + fake()->randomFloat(3, -0.1, 0.1)));

            // Mortality: low but increases with heat stress and age
            $dailyMortality = fake()->randomFloat(2, 0.0, 0.3);
            $cumulativeMortality += $dailyMortality;

            $batch[] = [
                'coop_id' => $coopId,
                'date' => $current->toDateString(),
                'total_feed' => $totalFeed,
                'average_weight' => $averageWeight,
                'fcr' => $fcr,
                'mortality' => round($cumulativeMortality, 2),
            ];

            $current->addDay();
        }

        DailyPerformance::insert($batch);
    }

    /**
     * Generate device status heartbeat logs every 5 minutes.
     */
    private function seedDeviceStatusLogs(string $coopId, Carbon $start, Carbon $end): void
    {
        $batch = [];
        $current = $start->copy();

        while ($current->lte($end)) {
            // Simulate occasional offline periods (2% chance)
            $isOnline = fake()->boolean(98);

            $batch[] = [
                'coop_id' => $coopId,
                'node_id' => $coopId,
                'connection_status' => $isOnline ? 'online' : 'offline',
                'power_status' => $isOnline ? 'AC Power' : fake()->randomElement(['AC Power', 'Battery Backup', 'Power Loss']),
                'last_seen' => $current->copy()->toDateTimeString(),
            ];

            // Only keep recent logs (last 24 hours at 5-min intervals = 288 entries per coop)
            $current->addMinutes(5);

            // Only seed last 24h worth of device status
            if ($current->lt($end->copy()->subDay())) {
                $current = $end->copy()->subDay();
            }
        }

        foreach (array_chunk($batch, 200) as $chunk) {
            DeviceStatusLog::insert($chunk);
        }
    }

    /**
     * Generate MQTT message logs for the last 24 hours.
     */
    private function seedMqttMessages(string $coopId, Carbon $start, Carbon $end): void
    {
        $batch = [];
        $current = $end->copy()->subHours(24);
        $topics = [
            "farm/sensor/{$coopId}/data",
            "farm/actuator/{$coopId}/command",
            "farm/actuator/{$coopId}/status",
            "farm/device/{$coopId}/heartbeat",
        ];

        while ($current->lte($end)) {
            $topic = fake()->randomElement($topics);
            $payload = match (true) {
                str_contains($topic, 'sensor') => json_encode([
                    'temp' => fake()->randomFloat(1, 25, 36),
                    'hum' => fake()->randomFloat(1, 50, 90),
                    'weight' => fake()->randomFloat(1, 50, 300),
                ]),
                str_contains($topic, 'command') => json_encode([
                    'servo' => fake()->randomElement(['open', 'close']),
                    'target_g' => fake()->numberBetween(50, 150),
                ]),
                str_contains($topic, 'heartbeat') => json_encode([
                    'status' => 'alive',
                    'uptime' => fake()->numberBetween(1000, 86400),
                    'rssi' => fake()->numberBetween(-80, -30),
                ]),
                default => json_encode(['status' => 'ok']),
            };

            $batch[] = [
                'topic' => $topic,
                'payload' => $payload,
                'qos' => fake()->randomElement([0, 1, 2]),
                'status' => fake()->randomElement(['received', 'processed', 'acknowledged']),
                'received_at' => $current->copy()->toDateTimeString(),
            ];

            $current->addMinutes(fake()->numberBetween(1, 10));
        }

        MqttMessage::insert($batch);
    }

    /**
     * Get base feed requirement (g/bird/day) based on chicken age.
     */
    private function getBaseFeedForAge(int $ageInDays): float
    {
        return match (true) {
            $ageInDays <= 7 => 15 + ($ageInDays * 2),
            $ageInDays <= 14 => 30 + (($ageInDays - 7) * 3),
            $ageInDays <= 21 => 51 + (($ageInDays - 14) * 5),
            $ageInDays <= 28 => 86 + (($ageInDays - 21) * 5),
            $ageInDays <= 35 => 121 + (($ageInDays - 28) * 3),
            default => min(165, 142 + (($ageInDays - 35) * 2)),
        };
    }

    /**
     * Get expected weight (kg) based on chicken age following standard growth curve.
     */
    private function getExpectedWeight(int $ageInDays): float
    {
        return match (true) {
            $ageInDays <= 7 => 0.04 + ($ageInDays * 0.02),
            $ageInDays <= 14 => 0.18 + (($ageInDays - 7) * 0.04),
            $ageInDays <= 21 => 0.46 + (($ageInDays - 14) * 0.07),
            $ageInDays <= 28 => 0.95 + (($ageInDays - 21) * 0.09),
            $ageInDays <= 35 => 1.58 + (($ageInDays - 28) * 0.10),
            default => 2.28 + (($ageInDays - 35) * 0.08),
        };
    }
}
