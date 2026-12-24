<?php

use App\Models\User;

test('the home page redirects to the protected dashboard', function () {
    $this->get(route('home'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users reach the dashboard from the home page', function () {
    $this->actingAs(User::factory()->create())->followingRedirects()
        ->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page->component('dashboard'));
});
