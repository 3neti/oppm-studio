<?php

namespace App\Http\Controllers;

use App\Services\GoalInterpreter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoalInterpretationController extends Controller
{
    public function __invoke(Request $request, GoalInterpreter $interpreter): JsonResponse
    {
        $input = $request->validate([
            'goal' => 'required|string|max:180',
            'mode' => 'required|in:external,connected',
            'reply' => 'required_if:mode,external|prohibited_if:mode,connected|string|max:4096',
        ]);
        $goal = trim($input['goal']);
        $reply = $input['mode'] === 'connected' ? $interpreter->generate($goal) : $input['reply'];

        return response()->json($interpreter->review($goal, $reply), 200, ['Cache-Control' => 'private, no-store']);
    }
}
