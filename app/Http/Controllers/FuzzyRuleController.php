<?php

namespace App\Http\Controllers;

use App\Models\FuzzyRule;
use Illuminate\Http\Request;

class FuzzyRuleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $query = FuzzyRule::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', '%'.$search.'%')
                    ->orWhere('age_phase', 'like', '%'.$search.'%')
                    ->orWhere('thi_level', 'like', '%'.$search.'%')
                    ->orWhere('target_feed', 'like', '%'.$search.'%')
                    ->orWhere('multiplier', 'like', '%'.$search.'%');
            });
        }

        // Default sorting
        $fuzzyRules = $query->orderBy('age_phase')
            ->orderBy('thi_level')
            ->paginate(10)
            ->withQueryString();

        return inertia('fuzzy-rules/index', [
            'fuzzyRules' => $fuzzyRules,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'age_phase' => 'required|integer|between:1,6',
            'thi_level' => 'required|integer|between:1,4',
            'target_feed' => 'required|integer|min:0',
            'multiplier' => 'required|numeric|min:0',
            'description' => 'required|string|max:1000',
        ]);

        FuzzyRule::create($validated);

        return redirect()->back()->with('success', 'Fuzzy Rule berhasil ditambahkan!');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $fuzzyRule = FuzzyRule::findOrFail($id);

        $validated = $request->validate([
            'age_phase' => 'required|integer|between:1,6',
            'thi_level' => 'required|integer|between:1,4',
            'target_feed' => 'required|integer|min:0',
            'multiplier' => 'required|numeric|min:0',
            'description' => 'required|string|max:1000',
        ]);

        $fuzzyRule->update($validated);

        return redirect()->back()->with('success', 'Fuzzy Rule berhasil diperbarui!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $fuzzyRule = FuzzyRule::findOrFail($id);
        $fuzzyRule->delete();

        return redirect()->back()->with('success', 'Fuzzy Rule berhasil dihapus!');
    }
}
