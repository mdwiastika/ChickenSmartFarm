<?php

namespace App\Http\Controllers;

use App\Models\Coop;
use Illuminate\Http\Request;

class CoopController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $query = Coop::where('user_id', auth()->id());

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('coop_name', 'like', '%'.$search.'%')
                    ->orWhere('node_id', 'like', '%'.$search.'%');
            });
        }

        $coops = $query->latest('start_date')->paginate(10)->withQueryString();

        return inertia('coops/index', [
            'coops' => $coops,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('coops/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'node_id' => 'required|string|unique:coops,node_id',
            'coop_name' => 'required|string|max:255',
            'population' => 'required|integer|min:1',
            'start_date' => 'required|date',
        ]);

        $validated['user_id'] = auth()->id();
        Coop::create($validated);

        return redirect()->route('coops.index')->with('success', 'Kandang berhasil ditambahkan!');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Not implemented, dashboard handles showing specific coop data
        return redirect()->route('dashboard', ['coop' => $id]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);

        return inertia('coops/edit', [
            'coop' => $coop,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);

        $validated = $request->validate([
            'coop_name' => 'required|string|max:255',
            'population' => 'required|integer|min:1',
            'start_date' => 'required|date',
        ]);

        $coop->update($validated);

        return redirect()->route('coops.index')->with('success', 'Data kandang berhasil diperbarui!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);
        $coop->delete();

        return redirect()->route('coops.index')->with('success', 'Kandang berhasil dihapus!');
    }
}
