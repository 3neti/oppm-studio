<?php

namespace App\Http\Controllers;

use App\Services\ProvisionalPlan;
use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PlanningPreviewController extends Controller
{
    public function __invoke(Request $request, ProvisionalPlan $service, WorkPlanRenderer $renderer): Response
    {
        $input = $request->validate(['brief' => 'required|string|max:16384', 'proposal' => 'required|string|max:24000', 'format' => 'required|in:sheet,pdf,day0', 'month' => 'required_if:format,day0|date_format:Y-m|after_or_equal:1900-01|before:9997-01', 'leader' => 'required_if:format,day0|string|max:36']);
        $p = $service->proposal($input['brief'], $input['proposal'], $input['format'] === 'day0');
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($input['format'] === 'day0') {
            $yaml = $service->dayZero($p, $input['month'], $input['leader']);
            $plan = app(StudioPlanBuilder::class)->guestPlan(app(StudioYaml::class)->import($yaml));

            return response()->json(['elements' => $renderer->canvas($plan)->elements, 'yaml' => $yaml], 200, $headers);
        }
        $plan = $service->preview($p);
        if ($input['format'] === 'pdf') {
            return response($renderer->render($plan, a3: true), 200, $headers + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="provisional-oppm.pdf"']);
        }

        return response()->json(['proposal' => $p, 'elements' => $renderer->canvas($plan)->elements], 200, $headers);
    }
}
