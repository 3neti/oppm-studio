<?php

namespace App\Http\Controllers;

use App\Services\GoalPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoalPlanController extends Controller
{
    public function __invoke(Request $request, GoalPlan $service): JsonResponse
    {
        if (strtolower(trim(explode(';', $request->header('Content-Type', ''))[0])) !== 'application/yaml') {
            return response()->json(['message' => 'Send a planning brief as application/yaml.'], 415);
        }

        return response()->json($service->preview($request->getContent()), 200, ['Cache-Control' => 'private, no-store']);
    }
}
