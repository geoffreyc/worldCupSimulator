<?php

namespace App\Http\Controllers;

use App\Services\PredictionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PredictionController extends Controller
{
    public function __construct(private readonly PredictionService $predictions)
    {
    }

    public function predict(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'home' => 'required|string',
            'away' => 'required|string',
            'neutral' => 'sometimes|boolean',
            'knockout' => 'sometimes|boolean',
        ]);

        if ($validated['home'] === $validated['away']) {
            return response()->json(['message' => 'Pick two different teams.'], 422);
        }

        try {
            $prediction = $this->predictions->predict(
                $validated['home'],
                $validated['away'],
                $request->boolean('neutral', true),
                $request->boolean('knockout', false),
            );
        } catch (ModelNotFoundException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        return response()->json($prediction);
    }
}
