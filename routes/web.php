<?php

use App\Http\Controllers\CoopController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FcrReportController;
use App\Http\Controllers\FeedingMeasurementController;
use App\Http\Controllers\FuzzyRuleController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::patch('feeding-logs/{feedingLog}/measurement', [FeedingMeasurementController::class, 'update'])
        ->name('feeding-logs.measurement.update');
    Route::resource('coops', CoopController::class);
    Route::post('coops/{coop}/tare', [CoopController::class, 'tare'])->name('coops.tare');
    Route::post('coops/{coop}/device-settings', [CoopController::class, 'deviceSettings'])->name('coops.device-settings');
    Route::resource('fuzzy-rules', FuzzyRuleController::class)->except(['create', 'show', 'edit']);
    Route::get('reports/fcr', [FcrReportController::class, 'index'])->name('reports.fcr');
});

require __DIR__.'/settings.php';
