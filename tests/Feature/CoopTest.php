<?php

use App\Models\Coop;
use App\Models\User;

test('guests are redirected to login', function () {
    $response = $this->get('/coops');
    $response->assertRedirect(route('login'));
});

test('authenticated users can view coops page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get('/coops');
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('coops/index'));
});

test('authenticated users can create a coop', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->post('/coops', [
        'node_id' => 'AA:BB:CC:DD:EE:FF',
        'coop_name' => 'Kandang Utama',
        'population' => 1200,
        'start_date' => '2026-06-01',
    ]);

    $response->assertRedirect(route('coops.index'));
    $this->assertDatabaseHas('coops', [
        'node_id' => 'AA:BB:CC:DD:EE:FF',
        'user_id' => $user->id,
        'coop_name' => 'Kandang Utama',
        'population' => 1200,
        'start_date' => '2026-06-01 00:00:00',
    ]);
});

test('coop creation fails with duplicate node_id', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Coop::factory()->create(['node_id' => '11:22:33:44:55:66']);

    $response = $this->post('/coops', [
        'node_id' => '11:22:33:44:55:66',
        'coop_name' => 'Kandang Baru',
        'population' => 500,
        'start_date' => '2026-06-01',
    ]);

    $response->assertSessionHasErrors(['node_id']);
});

test('authenticated users can update a coop', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $coop = Coop::factory()->create(['user_id' => $user->id]);

    $response = $this->put("/coops/{$coop->node_id}", [
        'coop_name' => 'Kandang Updated',
        'population' => 1500,
        'start_date' => '2026-06-02',
    ]);

    $response->assertRedirect(route('coops.index'));
    $this->assertDatabaseHas('coops', [
        'node_id' => $coop->node_id,
        'coop_name' => 'Kandang Updated',
        'population' => 1500,
    ]);
});

test('authenticated users can delete a coop', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $coop = Coop::factory()->create(['user_id' => $user->id]);

    $response = $this->delete("/coops/{$coop->node_id}");

    $response->assertRedirect(route('coops.index'));
    $this->assertDatabaseMissing('coops', [
        'node_id' => $coop->node_id,
    ]);
});

test('search filters coops by coop_name', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Coop::factory()->create([
        'user_id' => $user->id,
        'coop_name' => 'Coop Alpha',
    ]);
    Coop::factory()->create([
        'user_id' => $user->id,
        'coop_name' => 'Coop Beta',
    ]);

    $response = $this->get('/coops?search=Alpha');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('coops/index')
        ->has('coops.data', 1)
        ->where('coops.data.0.coop_name', 'Coop Alpha')
    );
});
