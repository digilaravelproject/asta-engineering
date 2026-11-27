<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\State;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'type' => ['sometimes', Rule::in(['S', 'U'])],
        ]);

        $states = State::query()
            ->when(isset($validated['q']), fn ($query) => $query->where('name', 'like', '%'.$validated['q'].'%'))
            ->when(isset($validated['type']), fn ($query) => $query->where('type', $validated['type']))
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $states,
            'count' => $states->count(),
        ]);
    }
}
