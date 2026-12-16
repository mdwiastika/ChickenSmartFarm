<?php

use App\Models\Coop;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard defaults to the first coop and remembers the selected coop', function () {
    $user = User::factory()->create();
    $first = Coop::factory()->for($user)->create(['created_at' => now()->subDay()]);
    $second = Coop::factory()->for($user)->create();
    $cookieName = 'dashboard_coop_'.$user->id;

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedCoop', $first->node_id));

    $this->get(route('dashboard', ['coop' => $second->node_id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedCoop', $second->node_id))
        ->assertCookie($cookieName, $second->node_id);

    $this->withCookie($cookieName, $second->node_id)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedCoop', $second->node_id));

    $second->delete();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedCoop', $first->node_id));
});

test('the dashboard ignores a coop owned by another user', function () {
    $user = User::factory()->create();
    $ownCoop = Coop::factory()->for($user)->create();
    $otherCoop = Coop::factory()->create();
    $cookieName = 'dashboard_coop_'.$user->id;

    $this->actingAs($user)->withCookie($cookieName, $otherCoop->node_id)
        ->get(route('dashboard', ['coop' => $otherCoop->node_id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedCoop', $ownCoop->node_id))
        ->assertCookieMissing($cookieName);
});
