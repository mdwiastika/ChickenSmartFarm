<?php

use App\Models\FuzzyRule;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get('/fuzzy-rules');
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the fuzzy rules page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get('/fuzzy-rules');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('fuzzy-rules/index'));
});

test('authenticated users can create a fuzzy rule', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->post('/fuzzy-rules', [
        'age_phase' => 2,
        'thi_level' => 3,
        'target_feed' => 150,
        'multiplier' => 1.25,
        'description' => 'Test Rule Description',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('fuzzy_rules', [
        'age_phase' => 2,
        'thi_level' => 3,
        'target_feed' => 150,
        'multiplier' => 1.25,
        'description' => 'Test Rule Description',
    ]);
});

test('creation fails with invalid input', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->post('/fuzzy-rules', [
        'age_phase' => 7, // out of range (1-6)
        'thi_level' => 5, // out of range (1-4)
        'target_feed' => -10, // negative target feed
        'multiplier' => -0.5, // negative multiplier
        'description' => '', // empty
    ]);

    $response->assertSessionHasErrors(['age_phase', 'thi_level', 'target_feed', 'multiplier', 'description']);
});

test('authenticated users can update a fuzzy rule', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $rule = FuzzyRule::factory()->create();

    $response = $this->put("/fuzzy-rules/{$rule->id}", [
        'age_phase' => 4,
        'thi_level' => 2,
        'target_feed' => 180,
        'multiplier' => 0.95,
        'description' => 'Updated Description',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('fuzzy_rules', [
        'id' => $rule->id,
        'age_phase' => 4,
        'thi_level' => 2,
        'target_feed' => 180,
        'multiplier' => 0.95,
        'description' => 'Updated Description',
    ]);
});

test('authenticated users can delete a fuzzy rule', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $rule = FuzzyRule::factory()->create();

    $response = $this->delete("/fuzzy-rules/{$rule->id}");

    $response->assertRedirect();
    $this->assertDatabaseMissing('fuzzy_rules', [
        'id' => $rule->id,
    ]);
});

test('search filters fuzzy rules by description', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    FuzzyRule::factory()->create(['description' => 'Rule Alpha']);
    FuzzyRule::factory()->create(['description' => 'Rule Beta']);

    $response = $this->get('/fuzzy-rules?search=Alpha');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('fuzzy-rules/index')
        ->has('fuzzyRules.data', 1)
        ->where('fuzzyRules.data.0.description', 'Rule Alpha')
    );
});
