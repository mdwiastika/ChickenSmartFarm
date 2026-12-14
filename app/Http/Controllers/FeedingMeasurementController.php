<?php

namespace App\Http\Controllers;

use App\Models\FeedingLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FeedingMeasurementController extends Controller
{
    public function update(Request $request, FeedingLog $feedingLog): RedirectResponse
    {
        abort_unless($request->user()->coops()->whereKey($feedingLog->coop_id)->exists(), 404);

        $amount = ['numeric', 'decimal:0,1', 'min:0', 'max:99999999.9'];
        $validated = $request->validate([
            'opening_feed_grams' => ['nullable', ...$amount],
            'leftover_feed_grams' => ['required', ...$amount],
            'discarded_feed_grams' => ['nullable', ...$amount],
        ], [], [
            'opening_feed_grams' => 'sisa awal',
            'leftover_feed_grams' => 'sisa yang masih bisa dipakai',
            'discarded_feed_grams' => 'pakan yang dibuang',
        ]);

        $dispensed = $feedingLog->dispensedGrams();
        if ($dispensed === null) {
            throw ValidationException::withMessages(['leftover_feed_grams' => 'Berat pakan yang keluar belum tercatat pada sesi ini.']);
        }
        $opening = (float) ($validated['opening_feed_grams'] ?? 0);
        $leftover = (float) $validated['leftover_feed_grams'];
        $discarded = (float) ($validated['discarded_feed_grams'] ?? 0);

        if (round($leftover + $discarded, 1) > round($opening + $dispensed, 1)) {
            throw ValidationException::withMessages([
                'leftover_feed_grams' => 'Total sisa dan pakan yang dibuang melebihi jumlah pakan yang tersedia.',
            ]);
        }

        $feedingLog->update([
            'opening_feed_grams' => $opening,
            'leftover_feed_grams' => $leftover,
            'discarded_feed_grams' => $discarded,
            'feed_waste' => $discarded / 1000,
        ]);

        return to_route('dashboard', ['coop' => $feedingLog->coop_id]);
    }
}
