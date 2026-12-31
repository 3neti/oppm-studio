<?php

namespace App\Http\Controllers;

use App\Data\DashboardItemData;
use App\Services\StudioExamples;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GalleryController extends Controller
{
    public function __construct(private StudioExamples $examples, private WorkPlanRenderer $renderer) {}

    public function index(): InertiaResponse
    {
        return Inertia::render('Welcome', [
            'missingPlan' => session('missingPlan', false), 'currencies' => DashboardItemData::CURRENCIES,
            'hasWork' => StudioController::hasWork(),
            'examples' => array_map(function (string $key): array {
                $plan = $this->examples->plan($key);

                return [
                    'key' => $key,
                    'title' => $plan->project(),
                    'goal' => $plan->wig(),
                    'tasks' => $plan->initiatives->count(),
                    'days' => $plan->timeline->horizon_months * $plan->timeline->period_days,
                    'duration' => $plan->timeline->period_days === 7 ? $plan->timeline->horizon_months.' weeks' : $plan->timeline->horizon_months.' days',
                    'elements' => $this->renderer->canvas($plan)->elements,
                ];
            }, $this->examples->keys()),
        ]);
    }

    public function download(string $example, string $format): Response
    {
        $yaml = $format === 'yaml';
        $content = $yaml ? $this->examples->yaml($example) : $this->renderer->render($this->examples->plan($example));

        return response($content, 200, [
            'Content-Type' => $yaml ? 'application/yaml' : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="oppm-'.$example.'.'.$format.'"',
        ]);
    }
}
