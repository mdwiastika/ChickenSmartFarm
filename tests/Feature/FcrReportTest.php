<?php

use App\Models\Coop;
use App\Models\DailyPerformance;
use App\Models\FeedingLog;
use App\Models\User;

test('guests are redirected to login from FCR report', function () {
    $response = $this->get('/reports/fcr');
    $response->assertRedirect(route('login'));
});

test('authenticated users can view FCR report page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get('/reports/fcr');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('reports/fcr'));
});

test('empty state handles metrics safely when no coops exist', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get('/reports/fcr');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('metrics.total_feed', 0)
        ->where('metrics.average_weight', 0)
        ->where('metrics.current_fcr', 0)
        ->where('metrics.total_waste', 0)
    );
});

test('correct FCR metrics and calculations are passed to view', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $coop = Coop::factory()->create([
        'user_id' => $user->id,
        'population' => 1000,
    ]);

    DailyPerformance::create([
        'coop_id' => $coop->node_id,
        'date' => '2026-06-01',
        'total_feed' => 120.0,
        'average_weight' => 0.85,
        'fcr' => 1.45,
        'mortality' => 0.5,
    ]);

    DailyPerformance::create([
        'coop_id' => $coop->node_id,
        'date' => '2026-06-02',
        'total_feed' => 130.0,
        'average_weight' => 0.90,
        'fcr' => 1.42,
        'mortality' => 0.6,
    ]);

    FeedingLog::create([
        'coop_id' => $coop->node_id,
        'target_feed' => 0.135,
        'actual_feed' => 0.130,
        'feed_waste' => 0.020,
        'opening_feed_grams' => 0,
        'leftover_feed_grams' => 10,
        'discarded_feed_grams' => 20,
        'status' => 'Completed',
        'timestamp' => now(),
    ]);

    FeedingLog::create([
        'coop_id' => $coop->node_id,
        'target_feed' => 135,
        'actual_feed' => 130,
        'feed_waste' => 5,
        'status' => 'completed',
        'timestamp' => now(),
    ]);

    $response = $this->get('/reports/fcr');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('metrics.total_feed', 250) // 120 + 130
        ->where('metrics.average_weight', 0.90) // latest average weight
        ->where('metrics.current_fcr', 1.42) // latest FCR
        ->where('metrics.total_waste', 0.02)
        ->where('metrics.measured_sessions', 1)
        ->where('comparison.fuzzy.fcr', 1.42)
        ->where('comparison.conventional.fcr', 1.59) // 1.42 * 1.12 = 1.59
    );
});

test('FCR report search filters daily performances', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $coop = Coop::factory()->create(['user_id' => $user->id]);

    DailyPerformance::create([
        'coop_id' => $coop->node_id,
        'date' => '2026-06-01',
        'total_feed' => 120.0,
        'average_weight' => 0.85,
        'fcr' => 1.45,
        'mortality' => 0.5,
    ]);

    DailyPerformance::create([
        'coop_id' => $coop->node_id,
        'date' => '2026-06-02',
        'total_feed' => 130.0,
        'average_weight' => 0.90,
        'fcr' => 1.42,
        'mortality' => 0.6,
    ]);

    $response = $this->get('/reports/fcr?search=2026-06-02');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('performances.data', 1)
        ->where('performances.data.0.date', '2026-06-02T00:00:00.000000Z')
    );
});
