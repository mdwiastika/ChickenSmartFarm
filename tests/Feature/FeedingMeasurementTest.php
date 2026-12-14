<?php

use App\Models\Coop;
use App\Models\FeedingLog;
use App\Models\User;

test('the coop owner can record and correct leftovers and waste for the same session', function () {
    $owner = User::factory()->create();
    $coop = Coop::factory()->create(['user_id' => $owner->id]);
    $session = FeedingLog::factory()->create([
        'coop_id' => $coop->node_id,
        'actual_feed' => 0.120,
        'feed_waste' => null,
        'timestamp' => now(),
    ]);
    $url = route('feeding-logs.measurement.update', $session);

    $this->actingAs($owner)->patch($url, ['leftover_feed_grams' => 20])
        ->assertRedirect(route('dashboard', ['coop' => $coop->node_id]));

    $session->refresh();
    expect($session->consumedGrams())->toBe(100.0)
        ->and($session->feed_waste)->toBe(0.0);

    $this->patch($url, [
        'opening_feed_grams' => '15.5',
        'leftover_feed_grams' => 20,
        'discarded_feed_grams' => '10.5',
    ])->assertValid();

    $session->refresh();
    expect($session->consumedGrams())->toBe(105.0)
        ->and($session->feed_waste)->toBe(0.0105)
        ->and($session->actual_feed)->toBe(0.120);
    $this->assertDatabaseCount('feeding_logs', 1);

    $this->get(route('dashboard', ['coop' => $coop->node_id]))
        ->assertInertia(fn ($page) => $page->loadDeferredProps('tables', fn ($tables) => $tables
            ->where('feedingLogs.0.consumed_grams', fn ($value) => (float) $value === 105.0)
            ->where('feedingLogs.0.discarded_feed_grams', 10.5)));
});

test('the form rejects inconsistent measurements and an unknown dispensed weight', function () {
    $owner = User::factory()->create();
    $coop = Coop::factory()->create(['user_id' => $owner->id]);
    $session = FeedingLog::factory()->create(['coop_id' => $coop->node_id, 'actual_feed' => 0.120, 'feed_waste' => null]);
    $url = route('feeding-logs.measurement.update', $session);

    $this->actingAs($owner)->patch($url, ['leftover_feed_grams' => 100, 'discarded_feed_grams' => 21])
        ->assertSessionHasErrors('leftover_feed_grams');
    $this->patch($url, ['leftover_feed_grams' => -1])->assertSessionHasErrors('leftover_feed_grams');

    $session->update(['actual_feed' => null]);
    $this->patch($url, ['leftover_feed_grams' => 0])->assertSessionHasErrors('leftover_feed_grams');
    expect($session->fresh()->leftover_feed_grams)->toBeNull();
});

test('users cannot view or change the measurements of a different coop', function () {
    $owner = User::factory()->create();
    $ownCoop = Coop::factory()->create(['user_id' => $owner->id]);
    $otherCoop = Coop::factory()->create();
    $session = FeedingLog::factory()->create(['coop_id' => $otherCoop->node_id]);

    $this->actingAs($owner)
        ->get(route('dashboard', ['coop' => $otherCoop->node_id]))
        ->assertInertia(fn ($page) => $page->where('selectedCoop', $ownCoop->node_id));

    $this->patch(route('feeding-logs.measurement.update', $session), ['leftover_feed_grams' => 0])
        ->assertNotFound();
});
