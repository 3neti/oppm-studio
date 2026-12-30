<?php

namespace App\Http\Controllers;

use App\Data\OppmData;
use App\Http\Requests\StudioProgressRequest;
use App\Services\OppmYamlLoader;
use App\Services\WorkPlanRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StudioController extends Controller
{
    private const DRAFT = 'studio.task7.day3';

    private const UNDO = self::DRAFT.'_undo';

    private const REDO = self::DRAFT.'_redo';

    public function __construct(private OppmYamlLoader $loader, private WorkPlanRenderer $renderer)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function sample(): OppmData
    {
        $plan = $this->loader->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
        foreach (session(self::DRAFT, []) as $index => $progress) {
            $task = $plan->initiatives[$index];
            $task->recordAccomplishments($progress['days']);
        }

        return $plan;
    }

    public function __invoke(): InertiaResponse
    {
        $plan = $this->sample();

        return Inertia::render('Studio', [
            'paper' => [0, 0, ...WorkPlanRenderer::PAGE_SIZE],
            'project' => $plan->project(),
            'elements' => $this->renderer->canvas($plan)->elements,
            'rows' => $plan->initiatives(),
            'groups' => $plan->keyResults(),
            'roles' => $plan->stakeholders(),
            'tasks' => $plan->initiatives->count(),
            'days' => $plan->timeline->horizon_months,
            'objectives' => $plan->key_results->count(),
            'edited' => session(self::DRAFT, []) !== [],
            'undoLabel' => last(session(self::UNDO, []))['label'] ?? null,
            'redoLabel' => last(session(self::REDO, []))['label'] ?? null,
        ]);
    }

    public function progress(StudioProgressRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $index = $request->integer('task') - 1;
        $task = $plan->initiatives[$index] ?? null;
        $marker = $request->integer('marker');
        if (! $task || $task->on_hold || $marker < $task->start_month || $marker > $task->end_month) {
            throw ValidationException::withMessages(['marker' => 'Choose a scheduled day on an active task.']);
        }

        $periods = match ($request->validated('scope')) {
            'through' => range($task->start_month, $marker),
            'entire' => range($task->start_month, $task->end_month),
            default => [$marker],
        };
        $values = $request->boolean('complete')
            ? array_unique([...$task->completed_months, ...$periods])
            : array_diff($task->completed_months, [$marker]);
        sort($values);
        if ($values !== $task->completed_months) {
            $label = match ($request->validated('scope')) {
                'through' => "Complete through Day {$marker}",
                'entire' => 'Complete entire task',
                default => ($request->boolean('complete') ? 'Complete' : 'Reopen')." Day {$marker}",
            };
            $this->remember(self::UNDO, $index, 'Task '.($index + 1).' · '.$label);
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.'.$index, ['days' => $values]);
        }

        return to_route('studio');
    }

    private function remember(string $stack, int $index, string $label): void
    {
        $previous = session(self::DRAFT.'.'.$index);
        session()->push($stack, compact('index', 'label', 'previous'));
    }

    private function restore(string $from, string $to): RedirectResponse
    {
        $history = session($from, []);
        $entry = array_pop($history);
        if ($entry !== null) {
            $this->remember($to, $entry['index'], $entry['label']);
            $key = self::DRAFT.'.'.$entry['index'];
            if ($entry['previous'] === null) {
                session()->forget($key);
            } else {
                session()->put($key, $entry['previous']);
            }
            session()->put($from, $history);
        }

        return to_route('studio');
    }

    public function undo(): RedirectResponse
    {
        return $this->restore(self::UNDO, self::REDO);
    }

    public function redo(): RedirectResponse
    {
        return $this->restore(self::REDO, self::UNDO);
    }

    public function reset(): RedirectResponse
    {
        session()->forget([self::DRAFT, self::UNDO, self::REDO]);

        return to_route('studio');
    }

    public function pdf(): Response
    {
        return response($this->renderer->render($this->sample()), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="task-7-day-3.pdf"',
        ]);
    }
}
