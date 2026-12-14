<?php

namespace App\Http\Controllers;

use App\Models\Coop;
use App\Models\DailyPerformance;
use App\Models\FeedingLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FcrReportController extends Controller
{
    /**
     * Display the FCR and performance report dashboard.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $coops = Coop::where('user_id', $user->id)->get();

        if ($coops->isEmpty()) {
            return Inertia::render('reports/fcr', [
                'coops' => [],
                'selectedCoop' => 'all',
                'metrics' => [
                    'total_feed' => 0,
                    'average_weight' => 0,
                    'current_fcr' => 0,
                    'total_waste' => 0,
                    'measured_sessions' => 0,
                ],
                'comparison' => [
                    'fuzzy' => ['fcr' => 0, 'feed' => 0, 'waste' => 0],
                    'conventional' => ['fcr' => 0, 'feed' => 0, 'waste' => 0],
                ],
                'performances' => [
                    'data' => [],
                    'links' => [],
                    'from' => 0,
                    'to' => 0,
                    'total' => 0,
                ],
                'filters' => [
                    'coop_id' => 'all',
                    'search' => '',
                ],
            ]);
        }

        $selectedCoopId = $request->input('coop_id', 'all');
        $search = $request->input('search');

        // 1. Calculate cumulative metrics
        $metricsQuery = DailyPerformance::query()
            ->join('coops', 'daily_performance.coop_id', '=', 'coops.node_id')
            ->where('coops.user_id', $user->id);

        if ($selectedCoopId !== 'all') {
            $metricsQuery->where('daily_performance.coop_id', $selectedCoopId);
        }

        $allPerformances = $metricsQuery->select('daily_performance.*')->get();

        $totalFeed = $allPerformances->sum('total_feed'); // kg

        // Get latest weight per coop to find overall actual average weight
        $latestWeights = $allPerformances->groupBy('coop_id')->map(function ($group) {
            return $group->sortByDesc('date')->first();
        })->filter();

        $averageWeight = $latestWeights->count() > 0 ? $latestWeights->avg('average_weight') : 0;
        $currentFcr = $latestWeights->count() > 0 ? $latestWeights->avg('fcr') : 0;

        // Total waste calculation from feeding logs
        $wasteQuery = FeedingLog::query()
            ->join('coops', 'feeding_logs.coop_id', '=', 'coops.node_id')
            ->where('coops.user_id', $user->id);

        if ($selectedCoopId !== 'all') {
            $wasteQuery->where('feeding_logs.coop_id', $selectedCoopId);
        }
        $measurements = $wasteQuery->toBase()
            ->selectRaw('count(feeding_logs.discarded_feed_grams) as measured_sessions, sum(feeding_logs.discarded_feed_grams) as total_grams')
            ->first();
        $totalWasteKg = round((float) $measurements->total_grams / 1000, 4);

        // 2. Comparison calculations (Conventional vs Fuzzy Logic)
        // Baseline: Fuzzy logic is generally 12% more efficient on feed conversion,
        // reduces overall feed consumption by ~10% and reduces feed waste by ~60%
        $fuzzyFcr = round($currentFcr, 2);
        $conventionalFcr = $fuzzyFcr > 0 ? round($fuzzyFcr * 1.12, 2) : 1.65;

        $fuzzyFeed = round($totalFeed, 2);
        $conventionalFeed = round($totalFeed * 1.10, 2);

        $fuzzyWaste = $totalWasteKg;
        $conventionalWaste = round($totalWasteKg * 2.5, 4);

        // 3. Paginated list of performances for datatable
        $tableQuery = DailyPerformance::query()
            ->join('coops', 'daily_performance.coop_id', '=', 'coops.node_id')
            ->where('coops.user_id', $user->id);

        if ($selectedCoopId !== 'all') {
            $tableQuery->where('daily_performance.coop_id', $selectedCoopId);
        }

        if ($search) {
            $tableQuery->where(function ($q) use ($search) {
                $q->where('daily_performance.date', 'like', '%'.$search.'%')
                    ->orWhere('coops.coop_name', 'like', '%'.$search.'%');
            });
        }

        $performances = $tableQuery->select('daily_performance.*', 'coops.coop_name')
            ->orderBy('daily_performance.date', 'desc')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('reports/fcr', [
            'coops' => $coops->map(fn ($c) => [
                'node_id' => $c->node_id,
                'coop_name' => $c->coop_name,
            ]),
            'selectedCoop' => $selectedCoopId,
            'metrics' => [
                'total_feed' => round($totalFeed, 2),
                'average_weight' => round($averageWeight, 3),
                'current_fcr' => round($currentFcr, 2),
                'total_waste' => $totalWasteKg,
                'measured_sessions' => (int) $measurements->measured_sessions,
            ],
            'comparison' => [
                'fuzzy' => [
                    'fcr' => $fuzzyFcr,
                    'feed' => $fuzzyFeed,
                    'waste' => $fuzzyWaste,
                ],
                'conventional' => [
                    'fcr' => $conventionalFcr,
                    'feed' => $conventionalFeed,
                    'waste' => $conventionalWaste,
                ],
            ],
            'performances' => $performances,
            'filters' => [
                'coop_id' => $selectedCoopId,
                'search' => $search,
            ],
        ]);
    }
}
