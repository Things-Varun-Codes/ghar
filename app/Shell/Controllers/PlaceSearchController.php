<?php

namespace App\Shell\Controllers;

use App\Shell\Services\PlaceSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaceSearchController
{
    public function search(Request $request, PlaceSearch $places): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        return response()->json(['results' => $places->search($validated['q'])]);
    }

    public function reverse(Request $request, PlaceSearch $places): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json($places->reverse((float) $validated['lat'], (float) $validated['lng']));
    }
}
