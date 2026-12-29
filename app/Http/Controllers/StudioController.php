<?php

namespace App\Http\Controllers;

use App\Data\OppmData;
use App\Services\OppmYamlLoader;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StudioController extends Controller
{
    public function __construct(private OppmYamlLoader $loader, private WorkPlanRenderer $renderer) {}

    private function sample(): OppmData
    {
        return $this->loader->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    }

    public function __invoke(): InertiaResponse
    {
        $plan = $this->sample();

        return Inertia::render('Studio', [
            'paper' => [0, 0, ...WorkPlanRenderer::PAGE_SIZE],
            'project' => $plan->project(),
            'elements' => $this->renderer->canvas($plan)->elements,
            'tasks' => $plan->initiatives->count(),
            'days' => $plan->timeline->horizon_months,
            'objectives' => $plan->key_results->count(),
            'pdfUrl' => route('studio.pdf', absolute: false),
        ]);
    }

    public function pdf(): Response
    {
        return response($this->renderer->render($this->sample()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="task-7-day-3.pdf"',
        ]);
    }
}
