<?php

namespace App\Http\Controllers;

use App\Data\DashboardItemData;
use App\Data\OppmData;
use App\Http\Middleware\RequireStudioPlan;
use App\Services\GoalInterpreter;
use App\Services\LocalProjects;
use App\Services\PlanComparison;
use App\Services\StudioExamples;
use App\Services\StudioPlanBuilder;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GalleryController extends Controller
{
    public function __construct(private StudioExamples $examples, private WorkPlanRenderer $renderer) {}

    public function index(StudioPlanBuilder $builder, PlanComparison $comparison): InertiaResponse
    {
        $active = null;
        if (RequireStudioPlan::active()) {
            $draft = session(RequireStudioPlan::DRAFT);
            $plan = $builder->guestPlan($draft);
            $active = ['project' => $plan->project(), 'stats' => $comparison->progress($plan), 'revision' => hash('sha256', StudioPlanBuilder::payload($draft)),
                'budget' => collect($plan->dashboard())->firstWhere('label', 'Budget spent')['target'] ?? null];
        }

        return Inertia::render('Welcome', [
            'goalAI' => ['instructions' => GoalInterpreter::INSTRUCTIONS, 'model' => GoalInterpreter::modelName()],
            'localProjects' => LocalProjects::available(request()),
            'missingPlan' => session('missingPlan', false),
            'currencies' => DashboardItemData::CURRENCIES,
            'canResumeMap' => $active !== null && $this->examples->executionSnapshot($draft) !== null,
            'hasWork' => $active !== null, 'activePlan' => $active,
            'orderReviews' => $this->orderReviews(StudioExamples::REVIEWS),
            'examples' => array_map(function (string $key): array {
                $plan = $this->examples->plan($key);

                return [
                    'key' => $key,
                    'title' => $key === 'orders' ? 'The First 100 Orders' : $plan->project(),
                    'score' => $key === 'orders' ? $this->orderScore($plan) : null,
                    'goal' => $plan->wig(),
                    'tasks' => $plan->initiatives->count(),
                    'days' => $plan->timeline->horizon_months * $plan->timeline->period_days,
                    'duration' => $plan->timeline->period_days === 7 ? $plan->timeline->horizon_months.' weeks' : $plan->timeline->horizon_months.' days',
                    'elements' => $this->renderer->canvas($plan)->elements,
                ];
            }, $this->examples->keys()),
        ]);
    }

    public function article(): InertiaResponse
    {
        $markdown = file_get_contents(resource_path('launch_article.md'));
        $sections = explode("\n## ", trim($markdown));

        return Inertia::render('Article', [
            'sections' => array_map(function (string $section): array {
                [$heading, $body] = explode("\n", $section, 2);

                return [
                    'heading' => ltrim($heading, '# '),
                    'html' => Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                ];
            }, $sections),
            'reviews' => $this->orderReviews(['orders' => 1] + StudioExamples::REVIEWS),
        ]);
    }

    /** @param array<string, int> $days */
    private function orderReviews(array $days): array
    {
        return collect($days)->map(function (int $day, string $key): array {
            $plan = $this->examples->plan($key);

            return ['key' => $key, 'day' => $day, 'score' => $this->orderScore($plan), 'elements' => $this->renderer->canvas($plan)->elements];
        })->values()->all();
    }

    private function orderScore(OppmData $plan): string
    {
        $orders = collect($plan->dashboard())->firstWhere('label', 'Paid orders');

        return $orders['current'].' / '.$orders['target'].' paid orders';
    }

    public function publications(): InertiaResponse
    {
        return Inertia::render('Publications');
    }

    public function publication(Request $request, string $document): BinaryFileResponse
    {
        $filename = match ($document) {
            'white-paper' => 'The-One-Page-Execution-System.pdf',
            'execution-map' => 'The-One-Page-Execution-Map.pdf',
            'worksheet' => 'Review-Agenda-and-Worksheet.pdf',
        };

        return response()->download(resource_path('publications/'.$filename), $filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('inline') ? 'inline' : 'attachment')->setPrivate();
    }

    public function videoActivity(): Response
    {
        return response()->noContent();
    }

    public function clearGuestData(Request $request): Response
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent()->header('Cache-Control', 'private, no-store');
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
