<?php

use App\Services\FeedingModel;

test('Laravel reproduces the notebook Sugeno output', function (int $age, float $temperature, float $humidity, float $target) {
    expect((new FeedingModel)->predict($age, $temperature, $humidity)['grams_per_bird'])->toBe($target);
})->with([
    [1, 22, 65, 15.0],
    [7, 33, 79, 34.7],
    [21, 30, 70, 95.7],
    [21, 35, 80, 75.0],
    [21, 27, 85, 112.0],
    [42, 40, 85, 132.0],
]);

test('the model rejects ages outside the notebook baseline', function () {
    expect(fn () => (new FeedingModel)->predict(43, 30, 70))->toThrow(InvalidArgumentException::class);
});
