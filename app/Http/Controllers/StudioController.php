<?php

namespace App\Http\Controllers;

use App\Data\DashboardItemData;
use App\Data\OppmData;
use App\Data\TimelineData;
use App\Http\Middleware\RequireStudioPlan;
use App\Http\Requests\StudioCreateRequest;
use App\Http\Requests\StudioDashboardRequest;
use App\Http\Requests\StudioDecisionRequest;
use App\Http\Requests\StudioDraftRequest;
use App\Http\Requests\StudioEscalationRequest;
use App\Http\Requests\StudioExampleRequest;
use App\Http\Requests\StudioExecutionRequest;
use App\Http\Requests\StudioForecastRequest;
use App\Http\Requests\StudioHeaderRequest;
use App\Http\Requests\StudioObjectiveRequest;
use App\Http\Requests\StudioPdfRequest;
use App\Http\Requests\StudioPeriodRequest;
use App\Http\Requests\StudioProgressRequest;
use App\Http\Requests\StudioRecoveryRequest;
use App\Http\Requests\StudioRemoveObjectiveRequest;
use App\Http\Requests\StudioRemoveRiskRequest;
use App\Http\Requests\StudioRemoveTaskRequest;
use App\Http\Requests\StudioReorderRequest;
use App\Http\Requests\StudioReviewRequest;
use App\Http\Requests\StudioRiskRequest;
use App\Http\Requests\StudioRoleRequest;
use App\Http\Requests\StudioRolesRequest;
use App\Http\Requests\StudioScheduleRequest;
use App\Http\Requests\StudioSummaryRequest;
use App\Http\Requests\StudioTaskRequest;
use App\Http\Requests\StudioTimelineRequest;
use App\Http\Requests\StudioUpdateRequest;
use App\Http\Requests\StudioYamlRequest;
use App\Services\BoardBrand;
use App\Services\BoardMeetingPdf;
use App\Services\BoardSnapshot;
use App\Services\ChildEscalations;
use App\Services\ExecutionCopies;
use App\Services\ExecutiveNarrative;
use App\Services\LocalProjects;
use App\Services\OppmYamlLoader;
use App\Services\PlanComparison;
use App\Services\ProjectNoteReview;
use App\Services\RecoveryPlans;
use App\Services\RiskNoteReview;
use App\Services\StudioExamples;
use App\Services\StudioPlanBuilder;
use App\Services\StudioPlanSchema;
use App\Services\StudioUpdate;
use App\Services\StudioYaml;
use App\Services\WorkPlanContent;
use App\Services\WorkPlanRenderer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StudioController extends Controller
{
    private const DRAFT = RequireStudioPlan::DRAFT;

    private const UNDO = self::DRAFT.'_undo';

    private const REDO = self::DRAFT.'_redo';

    public function __construct(private OppmYamlLoader $loader, private WorkPlanRenderer $renderer, private StudioPlanBuilder $builder, private RiskNoteReview $noteReview, private ProjectNoteReview $projectReview) {}

    public static function hasWork(): bool
    {
        return RequireStudioPlan::active();
    }

    public function localProjects(LocalProjects $projects): InertiaResponse
    {
        $catalog = $projects->catalog(request());
        $cards = [];
        foreach ($catalog as $key => $item) {
            $saved = $projects->saved($key);
            $description = $item['description'];
            if ($saved) {
                $plan = $this->builder->guestPlan($saved['draft']);
                $progress = app(PlanComparison::class)->progress($plan);
                $description = $plan->project().' · '.$progress['complete'].' of '.$progress['tasks'].' tasks complete · '.count($saved['draft']['weeklyReviews'] ?? []).' reviews';
            }
            $cards[] = [
                'savedAt' => $saved['savedAt'] ?? null,
                'key' => $key,
                'title' => $item['title'],
                'description' => $description,
                'reference' => isset($item['pdf']),
            ];
        }

        return Inertia::render('MyProjects', [
            'projects' => $cards, 'privateKey' => session(LocalProjects::ACTIVE.'.key'), 'saveError' => session('saveError'),
            'active' => self::hasWork() ? $this->sample()->project() : null,
            'revision' => hash('sha256', $this->draftPayload()),
        ]);
    }

    public function childReport(LocalProjects $projects, StudioYaml $yaml, ChildEscalations $checks, RecoveryPlans $plans): JsonResponse
    {
        $report = $this->childData($projects, $yaml, $checks, $plans);

        return response()->json($report + ['digest' => hash('sha256', json_encode($report, JSON_THROW_ON_ERROR))])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string,mixed> */
    private function childData(LocalProjects $projects, StudioYaml $yaml, ChildEscalations $checks, ?RecoveryPlans $plans = null): array
    {
        $link = $projects->relationship(request(), $yaml);
        abort_unless(($link['direction'] ?? null) === 'child', 404);
        $key = $link['target'];
        $saved = $projects->saved($key);
        $draft = $saved['draft'] ?? $yaml->import($projects->catalog(request())[$key]['yaml']);
        $child = $this->builder->guestPlan($draft);
        $counts = [];
        foreach ($child->initiatives as $task) {
            $status = $task->status();
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }

        $period = $this->builder->headerFields($child)['day'];

        $parent = $this->sample();
        $flags = $checks->compare($parent, $link['row'], $child, $counts, $period);
        foreach ($flags as $i => $flag) {
            $flags[$i]['issue'] = hash('sha256', json_encode([$key, $flag, $child->header->project_leader], JSON_THROW_ON_ERROR));
        }

        return [
            'title' => $link['title'], 'flags' => $flags, 'childKey' => $key,
            'parentStatus' => $parent->initiatives[$link['row'] - 1]->status(),
            'recoveries' => $plans?->threads(session(self::DRAFT, []), $draft, $key) ?? [],
            'revision' => hash('sha256', $this->draftPayload()),
            'savedAt' => $saved['savedAt'] ?? null,
            'project' => $child->project(),
            'leader' => $child->header->project_leader,
            'date' => $child->header->date,
            'period' => $period,
            'deadline' => $child->timeline->horizon_months,
            'counts' => $counts,
            'total' => $child->initiatives->count(),
            'metrics' => $this->dashboardRows($child),
            'risks' => array_map(fn (array $risk): array => array_intersect_key($risk, array_flip(['id', 'title', 'status', 'review_day', 'target_or_threshold'])), $child->risks()),
            'forecast' => WorkPlanContent::forecast($child),
        ];
    }

    /** @param array<string|int,mixed> $draft
     * @return list<array<string,mixed>>
     */
    private function escalations(array $draft): array
    {
        $closed = [];
        foreach ($draft['weeklyReviews'] ?? [] as $review) {
            foreach ($review['escalationResults'] ?? [] as $id => $result) {
                if ($result === 'Done') {
                    $closed[$id] = $review['date'];
                }
            }
        }

        return array_map(function (array $entry) use ($draft, $closed): array {
            $id = $entry['id'];
            $last = last($draft['recoveryReviews'][$id] ?? []);
            $status = $last['status'] ?? null;

            return $entry + [
                'closedOn' => $status === 'Closed' ? substr($last['at'], 0, 10) : ($closed[$id] ?? null),
                'requiresEvidence' => in_array($status, ['Accepted', 'Evidence returned'], true),
            ];
        }, $draft['escalations'] ?? []);
    }

    /** @param array<string|int,mixed> $draft
     * @param  array<string,mixed>|null  $link
     * @return list<array<string,mixed>>
     */
    private function recoveryThreads(array $draft, ?array $link, LocalProjects $projects, RecoveryPlans $plans): array
    {
        if (! $link) {
            return [];
        }
        $other = $projects->saved($link['target'])['draft'] ?? [];

        return $link['direction'] === 'child'
            ? $plans->threads($draft, $other, $link['target'])
            : $plans->threads($other, $draft, session(LocalProjects::ACTIVE.'.key'));
    }

    public function recordRecovery(StudioRecoveryRequest $request, LocalProjects $projects, StudioYaml $yaml, RecoveryPlans $plans): RedirectResponse
    {
        $input = $request->validated();
        $link = $projects->relationship(request(), $yaml);
        abort_unless($link, 404);
        $draft = session(self::DRAFT, []);
        $threads = $this->recoveryThreads($draft, $link, $projects, $plans);
        $thread = collect($threads)->firstWhere('id', $input['id']);
        if (! $thread || $input['revision'] !== hash('sha256', $this->draftPayload())) {
            throw ValidationException::withMessages(['id' => 'The request changed. Reload the project.']);
        }
        $plan = $this->sample();
        $event = $plans->event($thread, $input, $link['direction'] === 'child', $plan->header->project_leader);
        if ($link['direction'] === 'child') {
            if ($thread['status'] === 'Closed' && collect($threads)->contains(fn (array $other): bool => ! $other['closedOn'] && $other['code'] === $thread['code'])) {
                throw ValidationException::withMessages(['step' => 'Another request is open for this issue.']);
            }
            $path = 'recoveryReviews.'.$thread['id'];
            $value = [...$thread['history'], $event];
        } else {
            $path = 'recoveryEvents.'.$thread['cursor'];
            $value = $event;
        }
        data_set($draft, $path, $value);
        $this->checkHistorySize($yaml, $plan, $draft);
        $this->remember(self::UNDO, $path, 'Recovery plan · '.$event['status']);
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$path, $value);

        return to_route('studio');
    }

    public function recordEscalation(StudioEscalationRequest $request, LocalProjects $projects, StudioYaml $yaml, ChildEscalations $checks): RedirectResponse
    {
        $input = $request->validated();
        $draft = session(self::DRAFT, []);
        $report = $this->childData($projects, $yaml, $checks);
        $flag = collect($report['flags'])->firstWhere('issue', $input['issue']);
        if (! $flag || $input['revision'] !== hash('sha256', $this->draftPayload())) {
            throw ValidationException::withMessages(['issue' => 'The plan or issue changed. Refresh the report.']);
        }
        $entries = $this->escalations($draft);
        $index = collect($entries)->search(fn (array $e): bool => ! $e['closedOn'] && $e['child'] === $report['childKey'] && $e['code'] === $flag['code']);
        $ack = $input['step'] === 'acknowledge';
        if ($ack) {
            if ($index !== false) {
                throw ValidationException::withMessages(['issue' => 'Already acknowledged.']);
            }
            $index = count($entries);
            $entry = ['id' => (string) Str::uuid(), 'child' => $report['childKey'], 'code' => $flag['code'], 'title' => $flag['title'], 'by' => $this->sample()->header->project_leader, 'date' => $input['date']];
        } else {
            $entry = $draft['escalations'][$index] ?? null;
            if ($index === false || ! empty($entry['action']) || $entry['date'] !== $input['date']) {
                throw ValidationException::withMessages(['issue' => 'Acknowledge the issue first or review the existing request.']);
            }
            $entry += ['owner' => $report['leader'], 'action' => $input['action'], 'due' => $input['due']];
        }
        $draft['escalations'][$index] = $entry;
        $this->checkHistorySize($yaml, $this->sample(), $draft);
        $path = 'escalations.'.$index;
        $this->remember(self::UNDO, $path, $ack ? 'Acknowledge escalation' : 'Request corrective action');
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$path, $entry);

        return to_route('studio');
    }

    public function localReference(string $project, LocalProjects $projects): Response
    {
        $pdf = $projects->catalog(request())[$project]['pdf'] ?? null;
        abort_unless($pdf, 404);

        return response(base64_decode($pdf, true), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store']);
    }

    public function openLocalProject(string $project, LocalProjects $projects, StudioYaml $yaml): RedirectResponse
    {
        $item = $projects->catalog(request())[$project] ?? null;
        abort_unless($item, 404);
        if (request()->input('revision') !== hash('sha256', $this->draftPayload()) || (self::hasWork() && ! request()->boolean('replace'))) {
            throw ValidationException::withMessages(['plan' => 'The active plan changed. Refresh My Projects before opening another copy.']);
        }
        if (request()->has('linkedView')) {
            $active = session(LocalProjects::ACTIVE);
            $link = $projects->relationship(request(), $yaml);
            if (! $link || $link['target'] !== $project || request()->header('X-Studio-Project') !== $active['key'].':'.$active['version']) {
                throw ValidationException::withMessages(['plan' => 'The project link changed. Reopen My Projects.']);
            }
            $view = request()->validate(['linkedView' => 'required|in:Paper,Focus']);
            session()->flash('linkedView', $view['linkedView']);
        }
        $saved = $projects->saved($project);
        $draft = $saved['draft'] ?? $yaml->import($item['yaml']);
        $this->builder->guestPlan($draft);
        $response = $this->replaceDraft($draft);
        session()->put([LocalProjects::ACTIVE => ['key' => $project, 'version' => $saved['version'] ?? 'initial', 'savedAt' => $saved['savedAt'] ?? null], self::UNDO => $saved['undo'] ?? [], self::REDO => $saved['redo'] ?? []]);

        return $response;
    }

    public function exampleSchedule(string $example, StudioExamples $examples, StudioScheduleRequest $request): JsonResponse
    {
        $root = $examples->schedule($example, $request->validated());
        $timeline = $root['timeline'];
        $calendar = TimelineData::from(['horizon_months' => $timeline['periods'], 'stage_bands' => []] + $timeline);
        $dates = fn (bool $end): array => array_map(fn (int $period): string => $calendar->dateFor($period, $end)->toDateString(), range(1, $timeline['periods']));

        return response()->json([
            'periodDays' => $timeline['period_days'],
            'dates' => $dates(false), 'ends' => $dates(true),
            'tasks' => array_map(fn (array $task): array => array_intersect_key($task, array_flip(['title', 'start', 'end'])), $root['initiatives']),
            'milestones' => $timeline['stage_bands'],
        ]);
    }

    public function startExample(string $example, StudioExamples $examples, StudioExampleRequest $request): RedirectResponse
    {
        $mine = $request->validated('mode') === 'mine';
        $draft = $mine
            ? $examples->personalize($example, $request->validated())
            : $examples->draft($example);
        if ($request->boolean('blank')) {
            if (! self::hasWork()) {
                $this->replaceDraft($draft);
            }

            return to_route('studio')->with('startBlank', true);
        }
        if (self::hasWork() && ! $request->boolean('replace')) {
            if (! $mine && $request->boolean('retry') && session(self::DRAFT) === $draft) {
                return to_route('studio');
            }

            return back()->withErrors(['example' => 'There is already a plan in this session. Review it before replacing it.']);
        }

        return $this->replaceDraft($draft)->with('personalized', $mine);
    }

    private function baseline(): OppmData
    {
        $source = session(self::DRAFT.'.source');

        if ($source) {
            return app(StudioPlanSchema::class)->baseline($source);
        }
        $fixture = StudioYaml::testFixture();
        abort_unless($fixture, 410);

        return $this->loader->load($fixture);
    }

    private function sample(bool $includeHidden = false): OppmData
    {
        return $this->builder->renderDraft($this->baseline(), session(self::DRAFT, []), $includeHidden);
    }

    /** @return array<int, array<string, mixed>> */
    private function executionReviews(StudioExamples $examples, string $snapshot, array $draft, bool $includeOtherSheets = true): array
    {
        $reviews = [];
        foreach (['orders' => 1] + StudioExamples::REVIEWS as $key => $day) {
            $current = $key === $snapshot;
            $review = $current ? $draft : $examples->draft($key);
            $source = $review['source'];
            $reviews[$day] = [
                'elements' => $current || ! $includeOtherSheets ? null : $this->renderer->canvas($this->builder->guestPlan($review))->elements,
                'metrics' => $source['dashboard'],
                'decision' => $source['summary']['Decision'],
                'reviewDay' => $source['risks'][$day === 21 ? 1 : 0]['review_day'],
                'deadline' => $source['timeline']['periods'],
            ];
        }

        return $reviews;
    }

    public function rehearsal(StudioExamples $examples): InertiaResponse
    {
        $draft = $examples->draft('orders-14');
        $plan = $this->builder->guestPlan($draft);

        return Inertia::render('Rehearsal', [
            'reviews' => $this->executionReviews($examples, 'orders-14', $draft, false),
            'elements' => $this->renderer->canvas($plan)->elements,
            'rowCount' => count($plan->initiatives()),
            'paper' => [0, 0, ...WorkPlanRenderer::PAGE_SIZE],
        ]);
    }

    public function __invoke(PlanComparison $comparison, StudioExamples $examples, LocalProjects $projects, StudioYaml $yaml, RecoveryPlans $plans): InertiaResponse
    {
        $plan = $this->sample();

        $draft = array_filter(session(self::DRAFT, [])) !== [] ? session(self::DRAFT) : [];
        $payload = $this->draftPayload();
        $baseline = $this->baseline();
        $measures = $this->editorMeasures($plan);

        $snapshot = $examples->executionSnapshot($draft);
        $link = $projects->relationship(request(), $yaml);

        return Inertia::render('Studio', [
            'localProjects' => LocalProjects::available(request()), 'localProject' => session(LocalProjects::ACTIVE),
            'execution' => $draft['execution'] ?? $draft['source']['execution'] ?? null,
            'escalations' => $this->escalations($draft),
            'boardDecisions' => $this->decisions($draft),
            'weeklyReviews' => array_map(function (array $review): array {
                if (isset($review['boardSnapshot'])) {
                    $review['snapshotOrigin'] = $review['boardSnapshot']['origin'];
                    unset($review['boardSnapshot']);
                }

                return $review;
            }, $draft['weeklyReviews'] ?? []),
            'projectLink' => $link,
            'recoveries' => fn () => $this->recoveryThreads($draft, $link, $projects, $plans),
            'linkedView' => session('linkedView'),
            'taskKeys' => $this->taskOrder($plan),
            'executionMap' => fn () => $snapshot !== null ? $this->executionReviews($examples, $snapshot, $draft) : null,
            'autosaveFrom' => session('studio.autosaveFrom'),
            'startBlank' => session('startBlank', false),
            'personalized' => session('personalized', false),
            'independent' => isset($draft['source']),
            'pdfName' => $this->pdfName($plan),
            'blankElements' => Inertia::once(fn () => $this->renderer->canvas(null)->elements),
            'starterYaml' => file_get_contents(resource_path('oppm/studio_example.yaml')),
            'snapshot' => $draft ? Crypt::encryptString($payload) : null,
            'revision' => hash('sha256', $payload),
            'comparison' => $comparison->compare($baseline, $plan, $this->dashboardRows($baseline), $measures, ! isset($draft['source'])),
            'baselineStats' => $comparison->progress($baseline),
            'currentStats' => $comparison->progress($plan),
            'paper' => [0, 0, ...WorkPlanRenderer::PAGE_SIZE],
            'project' => $plan->project(),
            'header' => $this->builder->headerFields($plan),
            'milestones' => $this->builder->milestones($plan),
            'elements' => $this->renderer->canvas($plan)->elements,
            'rows' => $plan->initiatives(),
            'dashboard' => $this->dashboardRows($plan),
            'metricCapacity' => OppmYamlLoader::MAX_METRICS,
            'measures' => $measures,
            'forecastCapacity' => OppmYamlLoader::MAX_FORECASTS,
            'hiddenForecasts' => array_values(array_intersect(session(self::DRAFT.'.hiddenForecasts', []), ['Startup', 'Progress', ...array_map(fn (array $risk): string => 'Risk '.$risk['id'], $plan->risks())])),
            'summary' => $this->summaryRows($plan),
            'risks' => array_map(fn (array $risk): array => $risk + [
                'summary' => $plan->summary['Risk '.$risk['id']] ?? null,
            ], $plan->risks()),
            'groups' => $plan->keyResults(),
            'roleCapacity' => OppmYamlLoader::MAX_ROLES,
            'roles' => $plan->stakeholders(),
            'tasks' => $plan->initiatives->count(),
            'capacity' => OppmYamlLoader::MAX_TASKS,
            'objectiveCapacity' => OppmYamlLoader::MAX_OBJECTIVES,
            'availableObjective' => array_values($this->removedObjectives())[0] ?? null,
            'riskCapacity' => OppmYamlLoader::MAX_RISKS,
            'availableRisk' => $this->availableRisk(),
            'periodCapacity' => OppmYamlLoader::MAX_PERIODS,
            'days' => $plan->timeline->horizon_months,
            'periodDays' => $plan->timeline->period_days,
            'calendarLabels' => $plan->timeline->start_date ? array_map(fn (int $period): string => $plan->timeline->dateFor($period, true)->format($plan->timeline->period_days === TimelineData::MONTHLY ? 'M Y' : 'j M Y'), range(1, $plan->timeline->horizon_months)) : [],
            'dates' => $plan->timeline->start_date ? array_map(fn (int $day): string => $plan->timeline->periodLabel($day, true), range(1, $plan->timeline->horizon_months)) : [],
            'objectives' => $plan->key_results->count(),
            'edited' => $draft !== [],
            'undoLabel' => last(session(self::UNDO, []))['label'] ?? null,
            'redoLabel' => last(session(self::REDO, []))['label'] ?? null,
        ]);
    }

    private function summaryRows(OppmData $plan): array
    {
        $rows = [];
        $measures = $this->editorMeasures($plan);
        $milestones = $this->builder->milestones($plan);
        foreach (WorkPlanContent::forecast($plan) as [$heading, $entries]) {
            $text = $entries[0];
            $commentary = $plan->presentation['risk_commentary'][$heading] ?? null;
            $note = match ($heading) {
                'Startup' => session(self::DRAFT.'.notes.Startup', ''),
                'Progress' => explode('. ', $text, 2)[1] ?? '',
                default => $commentary ? $plan->summary[$heading] : $text,
            };
            $review = $commentary || $note === '' ? null : $this->projectReview->review(
                $note, $plan, session()->has(self::DRAFT.'.source') ? [] : $measures, $milestones,
                session(self::DRAFT.'.noteMilestones.'.$heading, $heading === 'Progress' ? $plan->presentation['baseline_milestones'] : [])
            );
            $rows[] = [
                'heading' => $heading,
                'commentary' => $commentary,
                'note_warnings' => $review['warnings'] ?? $plan->presentation['note_warnings'][$heading] ?? [],
                'suggestion' => $review['suggestion'] ?? null,
                'manual_forecast' => $commentary !== null && ! isset($plan->presentation['live_forecasts'][$heading]),
                'automatic' => $commentary ? '' : ($note === '' ? $text : rtrim(mb_substr($text, 0, -mb_strlen($note)))),
                'note' => $note,
                'status' => $plan->presentation['summary_status'][$heading],
                'limit' => match ($heading) {
                    'Startup' => 40,
                    'Progress' => 100,
                    default => 160,
                },
            ];
        }

        return $rows;
    }

    private function reviewDayChanges(OppmData $plan, callable $map): array
    {
        $changes = [];
        foreach ($plan->risks as $index => $risk) {
            if ($risk->review_day !== null && $map($risk->review_day) !== $risk->review_day) {
                $key = $this->riskKey($index);
                $changes[$key] = session(self::DRAFT.'.'.$key, []);
                $changes[$key]['review_day'] = $map($risk->review_day);
            }
        }

        return $changes;
    }

    public function reorderPeriod(StudioReorderRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $from = $request->integer('from');
        $to = $request->integer('to');
        $days = $plan->timeline->horizon_months;
        if (max($from, $to) > $days) {
            throw ValidationException::withMessages(['to' => 'Choose an existing day.']);
        }
        if ($from === $to) {
            return to_route('studio');
        }

        $periods = range(1, $days);
        $positions = array_combine($this->moveVisibleSlot($periods, $periods, $from, $to), $periods);
        $labels = $this->builder->milestones($plan);
        $header = $this->builder->headerFields($plan);
        $header['day'] = $positions[$header['day']];
        $changes = ['milestones' => $this->moveVisibleSlot($labels, $labels, $from, $to), 'header' => $header];
        $changes += $this->reviewDayChanges($plan, fn (int $day): int => $positions[$day]);
        $order = $this->taskOrder($plan);
        foreach ($plan->initiatives as $index => $task) {
            $schedule = array_map(fn (int $day): int => $positions[$day], range($task->start_month, $task->end_month));
            $start = min($schedule);
            $end = max($schedule);
            if ($end - $start + 1 !== count($schedule)) {
                throw ValidationException::withMessages(['to' => 'This move would split Task '.($index + 1).'. Keep its days together or move just the milestone in the inspector.']);
            }
            $completed = array_map(fn (int $day): int => $positions[$day], $task->completed_months);
            sort($completed);
            if ($start === $task->start_month && $end === $task->end_month && $completed === $task->completed_months) {
                continue;
            }
            $key = $order[$index];
            $draft = session(self::DRAFT.'.'.$key, []);
            $draft['plan']['start_month'] = $start;
            $draft['plan']['end_month'] = $end;
            $draft['days'] = $completed;
            $changes[$key] = $draft;
        }

        $this->remember(self::UNDO, array_keys($changes), "Move Day {$from} to Day {$to}");
        session()->forget(self::REDO);
        foreach ($changes as $key => $value) {
            session()->put(self::DRAFT.'.'.$key, $value);
        }

        return to_route('studio');
    }

    public function changePeriod(StudioPeriodRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $labels = $this->builder->milestones($plan);
        $day = $request->integer('day');
        $action = $request->validated('action');
        $remove = $action === 'remove';
        if ($request->integer('days') !== count($labels) || $day > count($labels)) {
            throw ValidationException::withMessages(['day' => 'Select a day on the current timeline.']);
        }
        if ($remove && (count($labels) === 1 || $labels[$day - 1] !== '')) {
            throw ValidationException::withMessages(['day' => 'Keep at least one day and move or clear any milestone first.']);
        }
        if (! $remove && count($labels) >= OppmYamlLoader::MAX_PERIODS) {
            throw ValidationException::withMessages(['day' => 'The timeline is full.']);
        }

        $position = $day + (int) ($action === 'after');
        array_splice($labels, $position - 1, $remove ? 1 : 0, $remove ? [] : ['']);
        $shift = static fn (int $date): int => $remove
            ? $date - (int) ($date > $position)
            : $date + (int) ($date >= $position);
        $header = $this->builder->headerFields($plan);
        $header['day'] = min(count($labels), $shift($header['day']));
        $changes = ['milestones' => $labels, 'header' => $header];
        $changes += $this->reviewDayChanges($plan, fn (int $day): ?int => $remove && $day === $position ? null : $shift($day));
        $order = $this->taskOrder($plan);
        foreach ($plan->initiatives as $index => $task) {
            if ($task->end_month < $position) {
                continue;
            }
            if ($remove && (in_array($position, $task->completed_months, true)
                || ($task->start_month === $position && $task->end_month === $position))) {
                throw ValidationException::withMessages(['day' => 'Reopen recorded work and reschedule single-day tasks first.']);
            }
            $key = $order[$index];
            $draft = session(self::DRAFT.'.'.$key, []);
            $draft['plan']['start_month'] = $shift($task->start_month);
            $draft['plan']['end_month'] = $task->end_month + ($remove ? -1 : 1);
            $draft['days'] = array_map($shift, $task->completed_months);
            $changes[$key] = $draft;
        }

        $this->remember(self::UNDO, array_keys($changes), ($remove ? 'Remove' : 'Insert').' Day '.$position);
        session()->forget(self::REDO);
        foreach ($changes as $key => $value) {
            session()->put(self::DRAFT.'.'.$key, $value);
        }

        return to_route('studio');
    }

    public function updateTimeline(StudioTimelineRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $labels = array_map(fn (?string $label): string => $label ?? '', $request->validated('milestones'));
        if (count($labels) !== $plan->timeline->horizon_months) {
            throw ValidationException::withMessages(['milestones' => 'Include one milestone field per project day.']);
        }
        if ($labels !== $this->builder->milestones($plan)) {
            $this->remember(self::UNDO, 'milestones', 'Edit timeline milestones');
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.milestones', $labels);
        }

        return to_route('studio');
    }

    public function updateHeader(StudioHeaderRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $fields = $request->validated();
        $fields['day'] = $request->integer('day');
        if ($fields['day'] > $plan->timeline->horizon_months) {
            throw ValidationException::withMessages(['day' => 'Choose a reporting day within the project timeline.']);
        }
        $fields['objective'] = preg_replace('/\s+/u', ' ', $fields['objective']);
        if ($fields != $this->builder->headerFields($plan)) {
            $this->remember(self::UNDO, 'header', 'Edit project header');
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.header', $fields);
        }

        return to_route('studio');
    }

    public function reorderRole(StudioReorderRequest $request): RedirectResponse
    {
        $roles = $this->sample()->stakeholders();
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($roles)) {
            throw ValidationException::withMessages(['to' => 'Choose an existing role column.']);
        }
        if ($from !== $to) {
            $code = $roles[$from - 1]['code'];
            $this->remember(self::UNDO, 'roster', "Move {$code} to column {$to}");
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.roster', $this->moveVisibleSlot($roles, $roles, $from, $to));
        }

        return to_route('studio');
    }

    public function addRole(StudioRoleRequest $request): RedirectResponse
    {
        return $this->changeRole($request, true);
    }

    public function removeRole(StudioRoleRequest $request): RedirectResponse
    {
        return $this->changeRole($request, false);
    }

    private function changeRole(StudioRoleRequest $request, bool $adding): RedirectResponse
    {
        $plan = $this->sample();
        $code = $request->validated('code');
        $roles = array_column($plan->stakeholders(), null, 'code');
        if ($adding) {
            if (isset($roles[$code]) || count($roles) >= OppmYamlLoader::MAX_ROLES) {
                throw ValidationException::withMessages(['code' => 'Choose an unused code and an available role column.']);
            }
            $roles[$code] = ['code' => $code, 'name' => $request->validated('name')];
        } else {
            if (! isset($roles[$code]) || count($roles) === 1) {
                throw ValidationException::withMessages(['code' => 'Select an existing role and keep at least one role.']);
            }
            unset($roles[$code]);
        }

        $changes = ['roster' => array_values($roles), 'names' => []];
        $paths = array_keys($changes);
        foreach (['tasks' => $plan->initiatives, 'risks' => $plan->risks] as $section => $rows) {
            $column = $request->validated($section, []);
            if ($adding && count($column) !== $rows->count()) {
                throw ValidationException::withMessages([$section => 'Include every row in the plan.']);
            }
            foreach ($rows as $index => $row) {
                $assignments = $row->raci;
                unset($assignments[$code]);
                if ($adding && isset($column[$index])) {
                    $assignments[$code] = $column[$index];
                }
                if ($assignments !== $row->raci) {
                    $path = $section === 'tasks' ? (string) $this->taskOrder($plan)[$index] : $this->riskKey($index);
                    $paths[] = $path;
                    $changes[$path.($section === 'tasks' ? '.plan.raci' : '.raci')] = $assignments;
                }
            }
        }
        $this->remember(self::UNDO, $paths, ($adding ? 'Add' : 'Remove').' role '.$code);
        session()->forget(self::REDO);
        foreach ($changes as $key => $value) {
            session()->put(self::DRAFT.'.'.$key, $value);
        }

        return to_route('studio');
    }

    public function updateRoles(StudioRolesRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $names = $this->validateRoles($plan, $request->validated('names'));
        $changes = [];
        $paths = [];
        if ($names != array_column($plan->stakeholders(), 'name', 'code')) {
            $changes['names'] = $names;
            $paths[] = 'names';
        }
        foreach (['tasks' => $plan->initiatives, 'risks' => $plan->risks] as $section => $rows) {
            $matrix = $request->validated($section);
            if (count($matrix) !== $rows->count()) {
                throw ValidationException::withMessages([$section => 'Include every row in the plan.']);
            }
            foreach ($rows as $index => $row) {
                $assignments = $this->validateRoles($plan, $matrix[$index]);
                if ($assignments != $row->raci) {
                    $path = $section === 'tasks' ? (string) $this->taskOrder($plan)[$index] : $this->riskKey($index);
                    $paths[] = $path;
                    $key = $path.($section === 'tasks' ? '.plan.raci' : '.raci');
                    $changes[$key] = $assignments;
                }
            }
        }
        if ($changes !== []) {
            $this->remember(self::UNDO, $paths, 'Edit roles and RACI');
            session()->forget(self::REDO);
            foreach ($changes as $key => $value) {
                session()->put(self::DRAFT.'.'.$key, $value);
            }
        }

        return to_route('studio');
    }

    /** @return array<int,string> Original column slots and their stable IDs. */
    private function removedObjectives(): array
    {
        $removed = [];
        foreach (session(self::DRAFT.'.objectives', []) as $slot => $fields) {
            if (isset($fields['removed'])) {
                $removed[$slot] = $fields['removed'];
            }
        }
        ksort($removed);

        return $removed;
    }

    /** @return list<int> Original slots, including any temporarily empty columns. */
    private function objectiveOrder(): array
    {
        return session(self::DRAFT.'.objectiveOrder', range(0, OppmYamlLoader::MAX_OBJECTIVES - 1));
    }

    private function visibleObjectiveSlots(): array
    {
        $removed = $this->removedObjectives();

        return array_filter($this->objectiveOrder(), fn (int $slot): bool => ! isset($removed[$slot]));
    }

    private function objectiveKey(int $index): string
    {
        return 'objectives.'.array_values($this->visibleObjectiveSlots())[$index];
    }

    public function reorderObjective(StudioReorderRequest $request): RedirectResponse
    {
        $slots = $this->visibleObjectiveSlots();
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($slots)) {
            throw ValidationException::withMessages(['to' => 'Choose an existing objective column.']);
        }
        if ($from !== $to) {
            $id = $this->sample()->key_results[$from - 1]->id;
            $this->remember(self::UNDO, 'objectiveOrder', "Move {$id} to column {$to}");
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.objectiveOrder', $this->moveVisibleSlot($this->objectiveOrder(), $slots, $from, $to));
        }

        return to_route('studio');
    }

    private function moveVisibleSlot(array $order, array $slots, int $from, int $to): array
    {
        $visible = array_values($slots);
        $moved = array_splice($visible, $from - 1, 1);
        array_splice($visible, $to - 1, 0, $moved);

        return array_replace($order, array_combine(array_keys($slots), $visible));
    }

    public function removeObjective(StudioRemoveObjectiveRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $id = $request->validated('id');
        $index = array_search($id, array_column($plan->keyResults(), 'id'), true);
        if ($index === false || $plan->key_results->count() <= 1) {
            throw ValidationException::withMessages(['id' => 'Select an existing objective and keep at least one column.']);
        }

        return $this->changeObjective($plan, $id, $this->objectiveKey($index), ['removed' => $id]);
    }

    public function addObjective(StudioObjectiveRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $id = $request->validated('id');
        $slot = array_search($id, $this->removedObjectives(), true);
        if ($slot === false || $plan->key_results->count() >= OppmYamlLoader::MAX_OBJECTIVES) {
            throw ValidationException::withMessages(['id' => 'Choose an available objective column.']);
        }
        $tasks = array_map('intval', $request->validated('tasks', []));
        $impacts = array_filter($request->validated('impacts', []));
        if (array_diff($tasks, range(1, $plan->initiatives->count())) || array_diff(array_keys($impacts), array_column($plan->risks(), 'id'))) {
            throw ValidationException::withMessages(['id' => 'Choose tasks and risks from this plan.']);
        }

        return $this->changeObjective($plan, $id, 'objectives.'.$slot, $request->safe()->only(['short_label', 'target']), $tasks, $impacts);
    }

    private function changeObjective(OppmData $plan, string $id, string $key, array $fields, array $tasks = [], array $impacts = []): RedirectResponse
    {
        $paths = [$key];
        $changes = [$key => $fields];
        $order = $this->taskOrder($plan);
        foreach ($plan->initiatives as $index => $task) {
            $linked = in_array($index + 1, $tasks, true);
            if ($linked !== in_array($id, $task->key_results, true)) {
                $path = (string) $order[$index];
                $paths[] = $path;
                $changes[$path.'.plan.key_results'] = $linked ? [...$task->key_results, $id] : array_values(array_diff($task->key_results, [$id]));
            }
        }
        foreach ($plan->risks as $index => $risk) {
            $impact = $impacts[$risk->id] ?? null;
            if (($risk->objective_impact[$id] ?? null) !== $impact) {
                $path = $this->riskKey($index);
                $paths[] = $path;
                $changes[$path.'.objective_impact'] = array_filter([...$risk->objective_impact, $id => $impact]);
            }
        }
        $this->remember(self::UNDO, $paths, (isset($fields['removed']) ? 'Remove' : 'Add').' objective '.$id);
        session()->forget(self::REDO);
        foreach ($changes as $path => $value) {
            session()->put(self::DRAFT.'.'.$path, $value);
        }

        return to_route('studio');
    }

    public function updateObjective(StudioObjectiveRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $id = $request->validated('id');
        $index = array_search($id, array_column($plan->keyResults(), 'id'), true);
        if ($index === false) {
            throw ValidationException::withMessages(['id' => 'Select an existing objective.']);
        }

        $fields = $request->safe()->only(['short_label', 'target']);
        $objective = $plan->key_results[$index];
        if ($objective->short_label !== $fields['short_label'] || $objective->target !== $fields['target']) {
            $key = $this->objectiveKey($index);
            $this->remember(self::UNDO, $key, 'Edit objective '.$id);
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.'.$key, $fields);
        }

        return to_route('studio');
    }

    public function reorderForecast(StudioReorderRequest $request): RedirectResponse
    {
        $headings = array_keys($this->sample()->summary);
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($headings)) {
            throw ValidationException::withMessages(['to' => 'Choose a visible forecast entry.']);
        }
        if ($from !== $to) {
            $heading = $headings[$from - 1];
            $this->remember(self::UNDO, 'forecastOrder', "Move {$heading} forecast to position {$to}");
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.forecastOrder', $this->moveVisibleSlot($headings, $headings, $from, $to));
        }

        return to_route('studio');
    }

    public function changeForecast(StudioForecastRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $heading = $request->validated('heading');
        $action = $request->validated('action');
        $hidden = session(self::DRAFT.'.hiddenForecasts', []);
        $custom = session(self::DRAFT.'.customForecasts', []);
        $key = 'hiddenForecasts';
        $count = count($plan->summary);
        if ($action !== 'remove' && $count >= OppmYamlLoader::MAX_FORECASTS) {
            throw ValidationException::withMessages(['heading' => 'Remove an entry to free a forecast row.']);
        }

        switch ($action) {
            case 'remove':
                if ($count <= 1 || ! isset($plan->summary[$heading])) {
                    throw ValidationException::withMessages(['heading' => 'Choose an existing entry and keep at least one row.']);
                }
                if (isset($custom[$heading])) {
                    unset($custom[$heading]);
                    $key = 'customForecasts';
                    $value = $custom;
                } else {
                    $value = [...$hidden, $heading];
                }
                break;
            case 'restore':
                if (! in_array($heading, $hidden, true) || ! isset($this->sample(true)->summary[$heading])) {
                    throw ValidationException::withMessages(['heading' => 'Choose a removed entry with an active source.']);
                }
                $value = array_values(array_diff($hidden, [$heading]));
                break;
            case 'link':
                $index = array_search($heading, array_map(fn (array $risk): string => 'Risk '.$risk['id'], $plan->risks()), true);
                if ($index === false || isset($plan->summary[$heading]) || in_array($heading, $hidden, true)) {
                    throw ValidationException::withMessages(['heading' => 'Choose a risk without a forecast.']);
                }
                $key = $this->riskKey($index);
                $value = session(self::DRAFT.'.'.$key, []);
                $value['summary'] = $request->validated('note');
                $value['note_context'] = $this->noteReview->context($plan->risks[$index]->toArray(), $plan);
                break;
            default:
                if (preg_match('/^risk /i', $heading) || in_array(strtolower($heading), array_map('strtolower', [...array_keys($plan->summary), ...$hidden]), true)) {
                    throw ValidationException::withMessages(['heading' => 'Choose a unique heading. Risk headings are reserved for linked risks.']);
                }
                $key = 'customForecasts';
                $value = $custom;
                $value[$heading] = $request->safe()->only(['note', 'status']);
        }
        if ($key === 'customForecasts') {
            $this->remember(self::UNDO, [$key, 'noteMilestones'], ucfirst($action).' '.$heading.' forecast');
            if ($action === 'add') {
                session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->builder->milestones($plan));
            } else {
                session()->forget(self::DRAFT.'.noteMilestones.'.$heading);
            }
        } else {
            $this->remember(self::UNDO, $key, ucfirst($action).' '.$heading.' forecast');
        }
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$key, $value);

        return to_route('studio');
    }

    public function updateSummary(StudioSummaryRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $heading = $request->validated('heading');
        $note = $request->validated('note') ?? '';
        $row = collect($this->summaryRows($plan))->firstWhere('heading', $heading);
        if (! $row) {
            throw ValidationException::withMessages(['heading' => 'Choose a visible forecast.']);
        }
        if (mb_strlen($note) > $row['limit']) {
            throw ValidationException::withMessages(['note' => 'Shorten the note to fit the page.']);
        }
        $custom = session(self::DRAFT.'.customForecasts', []);
        if (isset($custom[$heading])) {
            $entry = ['note' => $note, 'status' => $request->validated('status', $row['status'])];
            if ($custom[$heading] != $entry) {
                $this->remember(self::UNDO, ['customForecasts', 'noteMilestones'], 'Edit '.$heading.' forecast');
                if ($note !== $row['note']) {
                    session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->builder->milestones($plan));
                }
                session()->forget(self::REDO);
                session()->put(self::DRAFT.'.customForecasts.'.$heading, $entry);
            }

            return to_route('studio');
        }
        $manual = $request->boolean('manual_forecast', true);
        if ($row['note'] === $note && (! $row['commentary'] || $manual === $row['manual_forecast'])) {
            return to_route('studio');
        }

        $index = array_search($heading, array_map(fn (array $risk): string => 'Risk '.$risk['id'], $plan->risks()), true);
        $key = $index === false ? 'notes.'.$heading : $this->riskKey($index);
        $this->remember(self::UNDO, $index === false ? [$key, 'noteMilestones'] : $key, 'Edit '.$heading.' forecast');
        if ($index === false) {
            session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->builder->milestones($plan));
        }
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$key.($index === false ? '' : '.summary'), $note);
        if ($index !== false) {
            session()->put(self::DRAFT.'.'.$key.'.manual_forecast', $manual);
            if ($row['note'] !== $note) {
                session()->put(self::DRAFT.'.'.$key.'.note_context', $this->noteReview->context($plan->risks[$index]->toArray(), $plan));
            }
        }

        return to_route('studio');
    }

    private function dashboardRows(OppmData $plan): array
    {
        return array_map(fn (array $item): array => [
            'label' => $item['label'],
            'current' => (int) DashboardItemData::amount($item['current']),
            'target' => (int) DashboardItemData::amount($item['target']),
            ...DashboardItemData::unit($item['target']),
        ], $plan->dashboard());
    }

    private function editorMeasures(OppmData $plan): array
    {
        $draft = session(self::DRAFT.'.dashboard');
        if (isset($draft[0]['label'])) {
            return $draft;
        }

        return array_map(fn (array $row): array => $row + ['hidden' => false], $this->dashboardRows($plan));
    }

    public function reorderMetric(StudioReorderRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $labels = array_column($plan->dashboard(), 'label');
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($labels)) {
            throw ValidationException::withMessages(['to' => 'Choose a visible dashboard metric.']);
        }
        if ($from !== $to) {
            $label = $labels[$from - 1];
            $this->remember(self::UNDO, ['dashboard', 'metricOrder'], "Move {$label} to position {$to}");
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.dashboard', $this->editorMeasures($plan));
            session()->put(self::DRAFT.'.metricOrder', $this->moveVisibleSlot($labels, $labels, $from, $to));
        }

        return to_route('studio');
    }

    /** @param array<string,mixed> $draft
     * @return list<array<string,mixed>>
     */
    private function decisions(array $draft): array
    {
        $closed = [];
        foreach ($draft['weeklyReviews'] ?? [] as $review) {
            foreach ($review['decisionResults'] ?? [] as $id => $result) {
                if ($result === 'Done') {
                    $closed[$id] = $review['date'];
                }
            }
        }

        return array_map(fn (array $decision): array => $decision + ['closedOn' => $closed[$decision['id']] ?? null], $draft['boardDecisions'] ?? []);
    }

    public function recordDecision(StudioDecisionRequest $request, StudioYaml $yaml): RedirectResponse
    {
        if ($request->validated('revision') !== hash('sha256', $this->draftPayload())) {
            throw ValidationException::withMessages(['revision' => 'The plan changed. Reload before recording a decision.']);
        }
        $decision = ['id' => (string) Str::uuid()] + $request->safe()->except('revision');
        $draft = session(self::DRAFT, []);
        $draft['boardDecisions'][] = $decision;
        $this->checkHistorySize($yaml, $this->sample(), $draft);
        $path = 'boardDecisions.'.array_key_last($draft['boardDecisions']);
        $this->remember(self::UNDO, $path, 'Record board decision');
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$path, $decision);

        return to_route('studio');
    }

    /** @param array<string,mixed> $draft */
    private function checkHistorySize(StudioYaml $yaml, OppmData $plan, array $draft): void
    {
        $export = $yaml->export($plan, $draft);
        if (strlen($export) > 1048576 || substr_count($export, "\n") >= 12000) {
            throw ValidationException::withMessages(['date' => 'The history would exceed the YAML import limit. Export this plan before starting a new series.']);
        }
    }

    public function recordReview(StudioReviewRequest $request, StudioYaml $yaml, PlanComparison $comparison, StudioExamples $examples, LocalProjects $projects, ChildEscalations $checks, RecoveryPlans $plans): RedirectResponse
    {
        $input = $request->validated();
        if ($input['revision'] !== hash('sha256', $this->draftPayload())) {
            throw ValidationException::withMessages(['revision' => 'The plan changed. Reload before recording this review.']);
        }
        $draft = session(self::DRAFT, []);
        $reviews = $draft['weeklyReviews'] ?? [];
        $previous = last($reviews);
        if ($previous && $input['date'] <= $previous['date']) {
            throw ValidationException::withMessages(['date' => 'Choose a date after the last review.']);
        }
        $actions = array_filter($this->decisions($draft), fn (array $d): bool => ! $d['closedOn'] && $d['date'] <= $input['date']);
        $results = $input['decisionResults'] ?? [];
        if (count($actions) !== count($results) || array_diff(array_column($actions, 'id'), array_keys($results))) {
            throw ValidationException::withMessages(['decisionResults' => 'Review each open board action for this meeting.']);
        }
        $requests = array_filter($this->escalations($draft), fn (array $e): bool => isset($e['action']) && ! $e['closedOn'] && $e['date'] <= $input['date']);
        $followUp = $input['escalationResults'] ?? [];
        if (count($requests) !== count($followUp) || array_diff(array_column($requests, 'id'), array_keys($followUp))) {
            throw ValidationException::withMessages(['escalationResults' => 'Review each open corrective request.']);
        }
        foreach ($requests as $requestItem) {
            if ($requestItem['requiresEvidence'] && $followUp[$requestItem['id']] === 'Done') {
                throw ValidationException::withMessages(['escalationResults' => 'Review and close the completion evidence in Recovery plans.']);
            }
        }
        $prior = $previous['commitments'] ?? [];
        if (count($input['results']) !== count($prior)) {
            throw ValidationException::withMessages(['results' => 'Review every previous commitment.']);
        }
        $commitments = [];
        foreach ($input['results'] as $i => $result) {
            if ($result === 'Carry forward') {
                $commitments[] = $prior[$i];
            }
        }
        array_push($commitments, ...$input['commitments']);
        if (count($commitments) > 6 || (! $previous && ! $commitments && ! $actions && ! $requests)) {
            throw ValidationException::withMessages(['commitments' => 'Start with at least one commitment. Include up to six per review, counting carryovers.']);
        }
        $plan = $this->sample();
        $header = $this->builder->headerFields($plan);
        $mapping = $draft['execution'] ?? $draft['source']['execution'] ?? [];
        $example = $examples->executionSnapshot(array_diff_key($draft, ['weeklyReviews' => true]));
        $checkpoints = $mapping['checkpoints'] ?? (isset($mapping['checkpoint']) ? [$mapping['checkpoint']] : []);
        $review = [
            'meeting' => [
                'project' => $plan->project(),
                'day' => $header['day'],
                'days' => $plan->timeline->horizon_months,
                'periodDays' => $plan->timeline->period_days ?? 1,
                'complete' => $comparison->progress($plan)['complete'],
                'ends' => array_column($plan->initiatives(), 'end_month'),
                'outcome' => $mapping['outcome'] ?? null,
                'leads' => $mapping['leads'] ?? (isset($mapping['lead_metric']) ? [$mapping['lead_metric']] : []),
                'checks' => $checkpoints,
                'ordersAt14' => $example === null ? null : $this->executionReviews($examples, $example, $draft)[14]['metrics'][2]['current'],
                'actions' => array_values(array_map(fn (array $action): array => array_intersect_key($action, array_flip(['id', 'owner', 'due', 'action'])), $actions)),
            ],
            'date' => $input['date'], 'next' => $input['next'],
            'cutoff' => ($plan->timeline->period_days > 1 ? 'Period ' : 'Day ').$header['day'],
            'wig' => $mapping['wig'] ?? $header['objective'],
            'scoreboard' => $this->dashboardRows($plan),
            'results' => $input['results'], 'commitments' => $commitments,
        ];
        if ($followUp) {
            $review['escalationResults'] = $followUp;
        }
        if ($results) {
            $review['decisionResults'] = $results;
        }
        $index = count($reviews);
        $review['boardSnapshot'] = BoardSnapshot::capture($plan, $draft['boardDecisions'] ?? [], $input['date']);
        if (($projects->relationship($request, $yaml)['direction'] ?? null) === 'child') {
            $report = $this->childData($projects, $yaml, $checks, $plans);
            foreach ($report['recoveries'] as &$thread) {
                if (($followUp[$thread['id']] ?? null) === 'Done') {
                    $thread['closedOn'] = $input['date'];
                }
            }
            unset($thread);
            $review['boardSnapshot']['linked'] = $this->boardRows($plan, $report);
        }
        $draft['weeklyReviews'][] = $review;
        $this->checkHistorySize($yaml, $plan, $draft);
        $this->remember(self::UNDO, 'weeklyReviews.'.$index, 'Record weekly review');
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.weeklyReviews.'.$index, $review);

        return to_route('studio');
    }

    public function updateExecution(StudioExecutionRequest $request, StudioPlanSchema $schema): RedirectResponse
    {
        $plan = $this->sample();
        $mapping = $request->validated('execution');
        $schema->validateExecution($mapping, array_column($this->dashboardRows($plan), 'label'), $plan->timeline->horizon_months, $this->taskOrder($plan));
        if ($mapping !== session(self::DRAFT.'.execution', session(self::DRAFT.'.source.execution', []))) {
            $this->remember(self::UNDO, 'execution', 'Edit Execution Map');
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.execution', $mapping);
        }

        return to_route('studio');
    }

    public function updateDashboard(StudioDashboardRequest $request): RedirectResponse
    {
        $rows = $this->editorMeasures($this->sample());
        $input = $request->validated('measures');
        $independent = session()->has(self::DRAFT.'.source');
        ksort($input);
        $values = [];
        foreach ($input as $i => $row) {
            if (! isset($row['label'], $row['currency']) && (count($input) !== count($rows) || isset($row['label']) || isset($row['currency']))) {
                throw ValidationException::withMessages(['measures' => 'Include a name and unit for each metric.']);
            }
            $label = $row['label'] ?? $rows[$i]['label'];
            $currency = (bool) ($row['currency'] ?? $rows[$i]['currency']);
            $hidden = (bool) ($row['hidden'] ?? $rows[$i]['hidden'] ?? false);
            if ($independent && $hidden) {
                throw ValidationException::withMessages(['measures' => 'Remove a metric to take it off the dashboard.']);
            }
            if (! $independent && (($i < 2 && ($label !== $rows[$i]['label'] || ! $currency)) || ($i >= 2 && $hidden))) {
                throw ValidationException::withMessages(['measures' => 'Keep the two funding sources in USD. Only funding metrics can be hidden.']);
            }
            $code = $row['currency_code'] ?? (! isset($row['label']) ? ($rows[$i]['currency_code'] ?? null) : null);
            $values[] = [...($code && $currency ? ['currency_code' => $code] : []), 'label' => $label, 'current' => (int) $row['current'], 'target' => (int) $row['target'], 'currency' => $currency, 'hidden' => $hidden];
        }
        $count = count(array_filter($values, fn (array $row): bool => ! $row['hidden']));
        if ($count < 1 || $count > OppmYamlLoader::MAX_METRICS || count(array_unique(array_map('mb_strtolower', array_column($values, 'label')))) !== count($values)) {
            throw ValidationException::withMessages(['measures' => 'Use one to four visible metrics with unique names.']);
        }
        if ($values !== $rows) {
            $this->remember(self::UNDO, ['dashboard', 'metricOrder'], 'Edit dashboard');
            $order = session(self::DRAFT.'.metricOrder', []);
            session()->put(self::DRAFT.'.metricOrder', array_values(array_intersect($order, array_column($values, 'label'))));
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.dashboard', $values);
        }

        return to_route('studio');
    }

    /** @return list<int> Stable draft keys in display order. */
    private function taskOrder(OppmData $plan): array
    {
        return session(self::DRAFT.'.order', range(0, $plan->initiatives->count() - 1));
    }

    private function taskFields(StudioTaskRequest $request, OppmData $plan): array
    {
        $fields = $request->safe()->except('task');
        $fields['start_month'] = $request->integer('start_month');
        $fields['end_month'] = $request->integer('end_month');
        if ($fields['end_month'] > $plan->timeline->horizon_months) {
            throw ValidationException::withMessages(['end_month' => 'The schedule must fit within the project timeline.']);
        }
        if (array_diff($fields['key_results'], array_column($plan->keyResults(), 'id'))) {
            throw ValidationException::withMessages(['key_results' => 'Select objectives from this plan.']);
        }
        $fields['raci'] = $this->validateRoles($plan, $fields['raci']);

        return $fields;
    }

    public function reorderTask(StudioReorderRequest $request): RedirectResponse
    {
        $order = $this->taskOrder($this->sample());
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($order)) {
            throw ValidationException::withMessages(['to' => 'Choose a position within the task list.']);
        }
        if ($from !== $to) {
            $this->remember(self::UNDO, 'order', "Move Task {$from} to {$to}");
            $moved = array_splice($order, $from - 1, 1);
            array_splice($order, $to - 1, 0, $moved);
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.order', $order);
        }

        return to_route('studio');
    }

    public function addTask(StudioTaskRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $order = $this->taskOrder($plan);
        $position = $request->integer('task');
        if (count($order) >= OppmYamlLoader::MAX_TASKS || $position > count($order) + 1) {
            throw ValidationException::withMessages(['task' => 'Choose an available row within the one-page limit.']);
        }
        $fields = $this->taskFields($request, $plan);
        $key = max(OppmYamlLoader::MAX_TASKS - 1, max($order)) + 1;
        $this->remember(self::UNDO, ['order', (string) $key], 'Add Task '.$position);
        session()->forget(self::REDO);
        array_splice($order, $position - 1, 0, [$key]);
        session()->put(self::DRAFT.'.'.$key, ['plan' => $fields]);
        session()->put(self::DRAFT.'.order', $order);

        return to_route('studio');
    }

    public function removeTask(StudioRemoveTaskRequest $request): RedirectResponse
    {
        $order = $this->taskOrder($this->sample());
        $position = $request->integer('task');
        if (count($order) <= 1 || $position > count($order)) {
            throw ValidationException::withMessages(['task' => 'Select an existing task and keep at least one row.']);
        }
        $key = $order[$position - 1];
        $this->remember(self::UNDO, ['order', (string) $key], 'Remove Task '.$position);
        session()->forget(self::REDO);
        session()->forget(self::DRAFT.'.'.$key);
        array_splice($order, $position - 1, 1);
        session()->put(self::DRAFT.'.order', $order);

        return to_route('studio');
    }

    public function updateTask(StudioTaskRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $index = $request->integer('task') - 1;
        $task = $plan->initiatives[$index] ?? null;
        if (! $task) {
            throw ValidationException::withMessages(['task' => 'Select an existing task.']);
        }

        $fields = $this->taskFields($request, $plan);
        $key = $this->taskOrder($plan)[$index];
        if (array_diff($task->completed_months, range($fields['start_month'], $fields['end_month']))) {
            throw ValidationException::withMessages(['start_month' => 'Reopen recorded days before removing them from the schedule.']);
        }
        if ($fields != array_intersect_key($task->toArray(), $fields)) {
            $this->remember(self::UNDO, $key, 'Edit Task '.($index + 1));
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.'.$key.'.plan', $fields);
        }

        return to_route('studio');
    }

    private function validateRoles(OppmData $plan, array $raci): array
    {
        $roles = array_column($plan->stakeholders(), 'code');
        if (array_diff(array_keys($raci), $roles) || array_diff($roles, array_keys($raci))) {
            throw ValidationException::withMessages(['raci' => 'Include each project role exactly once.']);
        }

        return array_filter($raci, fn ($value) => $value !== null && $value !== '');
    }

    /** @return list<int> All slots, including temporarily removed risks. */
    private function riskOrder(): array
    {
        return session(self::DRAFT.'.riskOrder', range(0, OppmYamlLoader::MAX_RISKS - 1));
    }

    /** @return array<int,int> Display positions mapped to stable draft slots. */
    private function visibleRiskSlots(): array
    {
        $draft = session(self::DRAFT.'.risks', []);

        return array_filter($this->riskOrder(), fn (int $slot): bool => ! isset($draft[$slot]['removed']));
    }

    private function riskKey(int $index): string
    {
        return 'risks.'.array_values($this->visibleRiskSlots())[$index];
    }

    public function reorderRisk(StudioReorderRequest $request): RedirectResponse
    {
        $slots = $this->visibleRiskSlots();
        $from = $request->integer('from');
        $to = $request->integer('to');
        if (max($from, $to) > count($slots)) {
            throw ValidationException::withMessages(['to' => 'Choose a position within the risk register.']);
        }
        if ($from !== $to) {
            $risk = $this->sample()->risks[$from - 1];
            $this->remember(self::UNDO, 'riskOrder', "Move Risk {$risk->id} to {$to}");
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.riskOrder', $this->moveVisibleSlot($this->riskOrder(), $slots, $from, $to));
        }

        return to_route('studio');
    }

    private function availableRisk(): ?array
    {
        foreach (session(self::DRAFT.'.risks', []) as $index => $fields) {
            if (isset($fields['removed'])) {
                return ['slot' => $index + 1, 'id' => $fields['removed'], 'forecast' => $fields['forecast']];
            }
        }

        return null;
    }

    private function riskFields(StudioRiskRequest $request, OppmData $plan): array
    {
        $fields = $request->safe()->except('risk');
        if (isset($fields['review_day'])) {
            $fields['review_day'] = $request->integer('review_day');
            if ($fields['review_day'] > $plan->timeline->horizon_months) {
                throw ValidationException::withMessages(['review_day' => 'Choose a day within the project timeline.']);
            }
        }
        if (array_diff(array_keys($fields['objective_impact']), array_column($plan->keyResults(), 'id'))) {
            throw ValidationException::withMessages(['objective_impact' => 'Select objectives from this plan.']);
        }
        $fields['objective_impact'] = array_filter($fields['objective_impact']);
        $fields['raci'] = $this->validateRoles($plan, $fields['raci']);

        return $fields;
    }

    public function addRisk(StudioRiskRequest $request): RedirectResponse
    {
        $slot = $this->availableRisk();
        $plan = $this->sample();
        if (! $slot || $plan->risks->count() >= OppmYamlLoader::MAX_RISKS || $request->integer('risk') !== $slot['slot']) {
            throw ValidationException::withMessages(['risk' => 'Choose an available risk row.']);
        }
        $fields = $this->riskFields($request, $plan);
        if ($slot['forecast'] !== isset($fields['summary'])) {
            throw ValidationException::withMessages(['summary' => 'Include a fresh note only for a linked forecast row.']);
        }
        if ($slot['forecast'] && count($plan->summary) >= OppmYamlLoader::MAX_FORECASTS && ! in_array('Risk '.$slot['id'], session(self::DRAFT.'.hiddenForecasts', []), true)) {
            throw ValidationException::withMessages(['summary' => 'Free a forecast row before restoring this linked risk.']);
        }
        $fields += ['review_day' => null, 'manual_forecast' => isset($fields['summary'])];
        $key = 'risks.'.($request->integer('risk') - 1);
        $fields['note_context'] = $this->noteReview->context($fields, $plan);
        $this->remember(self::UNDO, $key, 'Add Risk '.$slot['id']);
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$key, $fields);

        return to_route('studio');
    }

    public function removeRisk(StudioRemoveRiskRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $risk = $plan->risks[$request->integer('risk') - 1] ?? null;
        if (! $risk || $risk->id !== $request->validated('id')) {
            throw ValidationException::withMessages(['risk' => 'Select an existing risk.']);
        }
        $key = $this->riskKey($request->integer('risk') - 1);
        if (count($plan->summary) === 1 && isset($plan->summary['Risk '.$risk->id])) {
            throw ValidationException::withMessages(['risk' => 'Add another forecast before removing the last linked entry.']);
        }
        $this->remember(self::UNDO, $key, 'Remove Risk '.$risk->id);
        session()->forget(self::REDO);
        session()->put(self::DRAFT.'.'.$key, [
            'removed' => $risk->id,
            'forecast' => isset($this->sample(true)->summary['Risk '.$risk->id]),
        ]);

        return to_route('studio');
    }

    public function updateRisk(StudioRiskRequest $request): RedirectResponse
    {
        $plan = $this->sample();
        $index = $request->integer('risk') - 1;
        $risk = $plan->risks[$index] ?? null;
        if (! $risk) {
            throw ValidationException::withMessages(['risk' => 'Select an existing risk.']);
        }
        $fields = $this->riskFields($request, $plan);
        $heading = 'Risk '.$risk->id;
        $current = $risk->toArray() + ['summary' => $this->sample(true)->summary[$heading] ?? null];
        $fields += ['review_day' => $risk->review_day, 'manual_forecast' => isset($fields['summary']) && $fields['summary'] !== $current['summary'] ? true : $risk->manual_forecast];
        if (isset($fields['summary']) && $current['summary'] === null) {
            throw ValidationException::withMessages(['summary' => 'This risk has no forecast entry.']);
        }
        if ($fields != array_intersect_key($current, $fields)) {
            $key = $this->riskKey($index);
            $this->remember(self::UNDO, $key, 'Edit '.$heading);
            session()->forget(self::REDO);
            $fields['note_context'] = isset($fields['summary']) && $fields['summary'] !== $current['summary']
                ? $this->noteReview->context($fields, $plan)
                : session(self::DRAFT.'.'.$key.'.note_context');
            session()->put(self::DRAFT.'.'.$key, $fields + ['summary' => $current['summary']]);
        }

        return to_route('studio');
    }

    private function draftPayload(): string
    {
        $draft = session(self::DRAFT, []);

        return StudioPlanBuilder::payload($draft);
    }

    public function updateProposal(StudioUpdateRequest $request, StudioUpdate $service): JsonResponse|RedirectResponse
    {
        $proposal = $request->validated('proposal');
        if ($proposal['revision'] !== substr(hash('sha256', $this->draftPayload()), 0, 16)) {
            throw ValidationException::withMessages(['proposal' => 'The plan has changed. Copy a fresh prompt.']);
        }
        $proof = $service->proof($proposal);
        $changes = $proposal['changes'];
        $apply = $request->routeIs('studio.applyUpdate');
        if ($apply) {
            $approved = $request->validated('approved');
            if (! hash_equals($proof, $request->validated('proof')) || array_diff($approved, array_column($changes, 'ref'))) {
                throw ValidationException::withMessages(['proposal' => 'Preview these changes again before approval.']);
            }
            $changes = array_values(array_filter($changes, fn (array $change) => in_array($change['ref'], $approved, true)));
        }
        $plan = $this->sample();
        $update = $service->prepare($plan, $changes, $this->editorMeasures($plan), $this->taskOrder($plan), array_values($this->visibleRiskSlots()), $this->builder->headerFields($plan)['day'], ! session()->has(self::DRAFT.'.source'));
        if (! $apply) {
            return response()->json(['rows' => $update['rows'], 'proof' => $proof]);
        }
        $roots = array_map(fn (string $path) => explode('.', $path, 2)[0], array_keys($update['writes']));
        $this->remember(self::UNDO, array_values(array_unique($roots)), 'AI Update');
        foreach ($update['writes'] as $path => $value) {
            session()->put(self::DRAFT.'.'.$path, $value);
        }
        session()->forget(self::REDO);

        return to_route('studio');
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
            $key = $this->taskOrder($plan)[$index];
            $this->remember(self::UNDO, $key, 'Task '.($index + 1).' · '.$label);
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.'.$key.'.days', $values);
        }

        return to_route('studio');
    }

    private function remember(string $stack, int|string|array $index, string $label): void
    {
        $previous = is_array($index)
            ? array_map(fn (string $key) => session(self::DRAFT.'.'.$key), $index)
            : session(self::DRAFT.'.'.$index);
        session()->push($stack, compact('index', 'label', 'previous'));
    }

    private function restore(string $from, string $to): RedirectResponse
    {
        $history = session($from, []);
        $entry = array_pop($history);
        if ($entry !== null) {
            $this->remember($to, $entry['index'], $entry['label']);
            $multiple = is_array($entry['index']);
            foreach ((array) $entry['index'] as $i => $path) {
                $previous = $multiple ? $entry['previous'][$i] : $entry['previous'];
                $key = self::DRAFT.'.'.$path;
                if ($previous === null) {
                    session()->forget($key);
                } else {
                    session()->put($key, $previous);
                }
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

    /** @return array<int|string,mixed> */
    private function savedChanges(StudioDraftRequest $request): array
    {
        try {
            $data = json_decode(Crypt::decryptString($request->validated('snapshot')), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $data = null;
        }
        if (($data['version'] ?? null) !== StudioYaml::version() || ! is_array($data['changes'] ?? null)) {
            throw ValidationException::withMessages(['snapshot' => 'This copy is damaged or belongs to another workspace. Your session is unchanged.']);
        }

        return $data['changes'];
    }

    public function restoreDraft(StudioDraftRequest $request): RedirectResponse
    {
        $expected = $request->validated('expectedRevision');
        if ($expected !== null && $expected !== (self::hasWork() ? hash('sha256', $this->draftPayload()) : 'none')) {
            throw ValidationException::withMessages(['snapshot' => 'The session changed in another tab. Refresh before restoring.']);
        }

        return $this->replaceDraft($this->savedChanges($request));
    }

    public function savedPdf(StudioDraftRequest $request): Response
    {
        $plan = $this->builder->guestPlan($this->savedChanges($request));

        return response($this->renderer->render($plan), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->pdfName($plan).'-A4-color.pdf"',
        ]);
    }

    public function exportYaml(StudioYaml $yaml): Response
    {
        return response($yaml->export($this->sample(), session(self::DRAFT, [])), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="studio-plan.yaml"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function importYaml(StudioYamlRequest $request, StudioYaml $yaml): RedirectResponse
    {
        return $this->replaceDraft($yaml->import($request->validated('yaml')));
    }

    /** @param array<int|string, mixed> $changes */
    private function replaceDraft(array $changes): RedirectResponse
    {
        if (empty($changes['source']) && ! StudioYaml::testFixture()) {
            throw ValidationException::withMessages(['plan' => 'This copy has no starting plan. Open a guest export instead.']);
        }
        if (! request()->routeIs('studio.reset')) {
            session()->forget(LocalProjects::ACTIVE);
        }
        session()->put(self::DRAFT, $changes);
        session()->forget([self::UNDO, self::REDO]);

        return to_route('studio');
    }

    /** @return array<string,mixed> */
    private function setupDraft(StudioCreateRequest $request, StudioPlanSchema $schema): array
    {
        $draft = $schema->draft($request->plan());
        if (! $request->has('forecast')) {
            return $draft;
        }
        $manual = $request->validated('forecast.manual', []);
        $risks = $draft['source']['risks'];
        $slots = OppmYamlLoader::MAX_FORECASTS - 1 - count($draft['customForecasts'] ?? []);
        if (array_diff(array_keys($manual), array_column($risks, 'id')) || count($manual) > $slots) {
            throw ValidationException::withMessages(['forecast' => 'Keep written forecasts within the available risk rows.']);
        }
        $rank = static fn (array $risk): array => [
            ! isset($manual[$risk['id']]),
            ['immediate' => 0, 'pending' => 1, 'resolved' => 2][$risk['status']],
            $risk['review_day'] ?? PHP_INT_MAX,
            -count(array_keys($risk['objective_impact'] ?? [], 'direct')),
        ];
        uasort($risks, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        $draft['forecastOrder'] = ['Progress'];
        foreach (array_slice($risks, 0, $slots, true) as $index => $risk) {
            $id = $risk['id'];
            $draft['risks'][$index] = ['summary' => $manual[$id] ?? $risk['title'], 'manual_forecast' => isset($manual[$id])];
            $draft['forecastOrder'][] = 'Risk '.$id;
        }

        return $draft;
    }

    public function previewPlan(StudioCreateRequest $request, StudioPlanSchema $schema): JsonResponse
    {
        $draft = $this->setupDraft($request, $schema);
        $plan = $this->builder->renderDraft($schema->baseline($draft['source']), $draft);
        if ($request->boolean('entry') && $plan->initiatives->count() < OppmYamlLoader::MAX_TASKS) {
            $plan->presentation['task_entry_height'] = 18;
        }

        $elements = $this->renderer->canvas($plan)->elements;
        if (! $request->has('forecast')) {
            return response()->json($elements);
        }
        $rows = [];
        foreach (WorkPlanContent::forecast($plan) as [$heading,$entries]) {
            $rows[] = ['heading' => $heading, 'text' => $entries[0], 'live' => $plan->presentation['risk_commentary'][$heading] ?? null];
        }

        return response()->json(['elements' => $elements, 'rows' => $rows]);
    }

    public function createPlan(StudioCreateRequest $request, StudioPlanSchema $schema): RedirectResponse
    {
        return $this->replaceDraft($this->setupDraft($request, $schema));
    }

    public function blankPdf(StudioPdfRequest $request): Response
    {
        $size = $request->validated('size', 'A4');
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($this->renderer->render(a3: $size === 'A3', blank: true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="oppm-blank-'.$size.'.pdf"',
        ]);
    }

    public function reset(StudioPlanSchema $schema): RedirectResponse
    {
        if ($key = session(LocalProjects::ACTIVE.'.key')) {
            $item = app(LocalProjects::class)->catalog(request())[$key] ?? null;
            abort_unless($item, 404);

            return $this->replaceDraft(app(StudioYaml::class)->import($item['yaml']));
        }
        if ($source = session(self::DRAFT.'.source')) {
            return $this->replaceDraft($schema->draft(['oppm' => $source]));
        }

        session()->forget([self::DRAFT, self::UNDO, self::REDO]);

        return to_route('studio');
    }

    private function pdfName(OppmData $plan): string
    {
        $project = Str::slug(preg_replace('/\bDay\s+\d+\s+simulation$/i', 'simulation', $plan->project())) ?: 'oppm';
        $day = $this->builder->headerFields($plan)['day'];

        return Str::limit($project, 80, '')."-day-{$day}";
    }

    public function compareMeetings(string $earlier, string $later, PlanComparison $comparison): JsonResponse
    {
        abort_unless(request()->query('revision') === hash('sha256', $this->draftPayload()), 409);
        $reviews = collect(session(self::DRAFT.'.weeklyReviews', []))->keyBy('date');
        abort_unless($earlier < $later && isset($reviews[$earlier]['boardSnapshot'],$reviews[$later]['boardSnapshot']), 404);
        [$start,$original] = BoardSnapshot::restore($reviews[$earlier]['boardSnapshot']);
        [$end,$current] = BoardSnapshot::restore($reviews[$later]['boardSnapshot']);
        $results = [];
        $before = [];
        foreach ($reviews as $day => $review) {
            if ($day > $later) {
                break;
            }
            foreach ($review['decisionResults'] ?? [] as $id => $result) {
                $results[$id] = ['result' => $result, 'date' => $day];
            }
            if ($day === $earlier) {
                $before = $results;
            }
        }

        return response()->json([
            'linked' => [$reviews[$earlier]['boardSnapshot']['linked'] ?? null, $reviews[$later]['boardSnapshot']['linked'] ?? null],
            'script' => ExecutiveNarrative::generate($end, $this->dashboardRows($end), $reviews[$earlier], $start)->text,
            'resolvedRisks' => collect($end->risks->all())->filter(fn ($risk): bool => $risk->status === 'resolved' && collect($start->risks->all())->contains(fn ($prior): bool => $prior->id === $risk->id && $prior->title === $risk->title && $prior->status !== 'resolved'))->pluck('title')->values()->all(),
            'immediateRisks' => collect($end->risks->all())->filter(fn ($risk): bool => $risk->status === 'immediate')->pluck('title')->values()->all(),
            'actions' => $comparison->boardActions($original, $current, $before, $results, $earlier, $later),
            'metrics' => $comparison->compare($start, $end, $this->dashboardRows($start), $this->dashboardRows($end), false),
            'sheetChanged' => $start->toArray() !== $end->toArray(),
            'details' => $comparison->sheetChanges($start, $end),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @param list<array<string,mixed>> $reviews
     * @return array{OppmData,list<array<string,mixed>>,string,ExecutiveNarrative,?array}
     */
    private function historicalMeeting(array $reviews, string $date): array
    {
        $snapshot = collect($reviews)->firstWhere('date', $date)['boardSnapshot'] ?? null;
        abort_unless($snapshot, 404);
        [$plan,$saved] = BoardSnapshot::restore($snapshot);
        $items = $this->decisions(['boardDecisions' => $saved, 'weeklyReviews' => array_filter($reviews, fn (array $review): bool => $review['date'] <= $date)]);
        $previous = collect($reviews)->last(fn (array $review): bool => $review['date'] < $date);
        $start = isset($previous['boardSnapshot']) ? BoardSnapshot::restore($previous['boardSnapshot'])[0] : null;
        $narrative = ExecutiveNarrative::generate($plan, $this->dashboardRows($plan), $previous, $start);

        return [$plan, $items, $snapshot['origin'], $narrative, $snapshot['linked'] ?? null];
    }

    public function archiveMeeting(string $date): JsonResponse
    {
        abort_unless(request()->query('revision') === hash('sha256', $this->draftPayload()), 409);
        [$plan,$items,,$narrative] = $this->historicalMeeting(session(self::DRAFT.'.weeklyReviews', []), $date);

        return response()->json(['project' => $plan->project(), 'items' => $items, 'narrative' => $narrative])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @param  list<array<string,mixed>>  $items
     * @return array<string,mixed>
     */
    private function revisionFacts(OppmData $plan, ?string $date, array $items = [], bool $summaryOnly = false): array
    {
        $actions = [];
        foreach ($items as $item) {
            if ($item['date'] > $date || ($item['closedOn'] && $item['closedOn'] < $date)) {
                continue;
            }
            $actions[] = [
                'id' => $item['id'], 'decision' => $item['decision'], 'outcome' => $item['outcome'],
                'action' => $item['action'], 'owner' => $item['owner'], 'due' => $item['due'],
                'status' => $item['closedOn'] === $date ? 'Completed' : ($item['due'] < $date ? 'Overdue' : 'Outstanding'),
            ];
        }

        return [
            'date' => $date, 'actions' => $actions,
            'tasks' => $summaryOnly ? [] : collect($plan->initiatives->all())->map(fn ($task): array => ['title' => $task->title, 'status' => $task->status()])->values()->all(),
            'metrics' => $summaryOnly ? [] : $this->dashboardRows($plan),
            'risks' => $summaryOnly ? [] : collect($plan->risks->all())->map(fn ($risk): array => ['title' => $risk->title, 'status' => $risk->status, 'owner' => $risk->owner])->values()->all(),
        ];
    }

    /** @param list<array<string,mixed>> $facts */
    private function archiveResponse(string $pdf, string $filename, array $facts): JsonResponse
    {
        return response()->json(['pdf' => base64_encode($pdf), 'filename' => $filename, 'facts' => $facts], 200, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  array<string,mixed>  $report
     * @return list<array{string,string,string}>
     */
    private function boardRows(OppmData $plan, array $report): array
    {
        $report['grid'] = app(PlanComparison::class)->progress($plan);
        $report['dashboard'] = collect($this->dashboardRows($plan))->firstWhere('label', 'Completed');

        return iterator_to_array(BoardMeetingPdf::briefingRows($report));
    }

    public function pdf(StudioPdfRequest $request, StudioExamples $examples, ExecutionCopies $copies): Response|JsonResponse
    {
        if ($request->has('revision') && $request->validated('revision') !== hash('sha256', $this->draftPayload())) {
            abort(409, 'The session changed. Refresh Studio before exporting.');
        }
        $brand = $request->routeIs('studio.brandedBook', 'studio.brandedPdf') ? new BoardBrand($request->validated('organization'), $request->validated('reference'), $request->validated('classification'), $request->validated('color'), $request->file('logo'), $request->integer('document_revision', 1)) : null;
        if ($brand && ($date = $request->validated('weekly'))) {
            $review = collect(session(self::DRAFT.'.weeklyReviews', []))->firstWhere('date', $date);
            abort_unless($review, 404);
            $sheet = null;
            if ($request->boolean('weekly_packet')) {
                abort_unless(isset($review['boardSnapshot']), 404, 'No saved OPPM for this meeting.');
                [$sheet] = BoardSnapshot::restore($review['boardSnapshot']);
            }
            $filename = (Str::slug($brand->reference) ?: 'weekly').($sheet ? '-packet-' : '-').$date.$brand->filenameSuffix().'.pdf';

            return response($this->renderer->weeklySummary($brand, $review, $request->validated('sections'), $sheet), 200, [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }
        if ($brand && ($report = $request->validated('comparison'))) {
            $levels = ['Public', 'Internal', 'Confidential', 'Restricted'];
            $level = max(array_map(fn (string $label): int => array_search($label, $levels, true), [$brand->classification, ...array_column($report['sources'], 'classification')]));
            $reportBrand = new BoardBrand($brand->name, $brand->reference, $levels[$level], $request->validated('color'), $brand->logo);
            $filename = sprintf('%s-comparison-rev-%02d-to-%02d.pdf', Str::slug($brand->reference) ?: 'oppm', $report['from'], $report['to']);

            return response($this->renderer->revisionReport($reportBrand, $report), 200, [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }
        $archive = $brand && $request->boolean('archive_facts');
        if ($from = $request->validated('book_from')) {
            $to = $request->validated('book_to');
            $reviews = session(self::DRAFT.'.weeklyReviews', []);
            $dates = collect($reviews)->filter(fn (array $entry): bool => isset($entry['boardSnapshot']) && $entry['date'] >= $from && $entry['date'] <= $to)->pluck('date')->all();
            abort_unless(($dates[0] ?? null) === $from && last($dates) === $to, 404);
            abort_if(count($dates) > 12, 422, 'Choose up to 12 historical packets.');
            $packets = [];
            foreach ($dates as $date) {
                [$plan,$items,$origin,$narrative,$linked] = $this->historicalMeeting($reviews, $date);
                $packets[] = ['date' => $date, 'plan' => $plan, 'items' => $items, 'origin' => $origin, 'metrics' => $this->dashboardRows($plan), 'meeting' => new BoardMeetingPdf($date, $items, $reviews, $origin, $narrative, $linked)];
            }

            $pdf = $this->renderer->boardBook($packets, $brand);
            if ($archive) {
                return $this->archiveResponse($pdf, 'board-book-'.$from.'-to-'.$to.$brand->filenameSuffix().'.pdf', array_map(fn (array $packet): array => $this->revisionFacts($packet['plan'], $packet['date'], $packet['items']), $packets));
            }

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="board-book-'.$from.'-to-'.$to.$brand?->filenameSuffix().'.pdf"',
            ]);
        }
        $plan = $this->sample();
        $size = $request->validated('size', 'A4');
        $appearance = $request->validated('appearance', 'color');
        $filename = $request->validated('filename', $this->pdfName($plan).'-'.$size.'-'.$appearance);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        if ($request->validated('execution_map')) {
            $draft = session(self::DRAFT, []);
            $mapping = $draft['execution'] ?? $draft['source']['execution'] ?? [];
            $task = array_search(($mapping['lead_task'] ?? 0) - 1, $this->taskOrder($plan), true);
            $store = $examples->executionSnapshot($draft) !== null;
            if ($request->has('map_day')) {
                abort_unless($store, 422);
                $day = $request->integer('map_day');
                $plan = $examples->plan(array_search($day, ['orders' => 1] + StudioExamples::REVIEWS, true));
            }

            return $copies->export($plan, $mapping, $store, $store ? 8 : ($task === false ? null : $task), $this->pdfName($plan), $request->validated('copy', 'annotated'), $disposition);
        }
        $meeting = null;
        $summaryOnly = false;
        if ($digest = $request->validated('consolidated')) {
            abort_unless(LocalProjects::available($request) && $request->routeIs('studio.pdf'), 404);
            $report = $this->childData(app(LocalProjects::class), app(StudioYaml::class), app(ChildEscalations::class), app(RecoveryPlans::class));
            abort_unless(hash_equals(hash('sha256', json_encode($report, JSON_THROW_ON_ERROR)), $digest), 409, 'The linked plan changed. Refresh the briefing before printing.');
            $draft = session(self::DRAFT, []);
            $date = now()->toDateString();
            $meeting = new BoardMeetingPdf($date, $this->decisions($draft), $draft['weeklyReviews'] ?? [], linked: $this->boardRows($plan, $report));
            $summaryOnly = ! $request->boolean('packet');
            $filename = 'consolidated-'.($summaryOnly ? 'summary-' : 'packet-').$date;
        } elseif ($date = $request->validated('meeting')) {
            $draft = session(self::DRAFT, []);
            $items = $this->decisions($draft);
            $reviews = $draft['weeklyReviews'] ?? [];
            abort_unless($size === 'A4' && $appearance === 'color', 422);
            $origin = null;
            $linked = null;
            $narrative = null;
            if ($request->boolean('historical')) {
                [$plan,$items,$origin,$narrative,$linked] = $this->historicalMeeting($reviews, $date);
                if (! $request->boolean('packet')) {
                    $narrative = null;
                }
            } else {
                abort_unless($items && in_array($date, array_column([...$items, ...$reviews], 'date'), true), 404);
            }
            $meeting = new BoardMeetingPdf($date, $items, $reviews, $origin, $narrative, $linked);
            $summaryOnly = ! $request->boolean('packet');
            $filename = ($origin ? 'historical-' : '').($summaryOnly ? 'board-summary-' : 'board-packet-').$date;
        }

        $pdf = $this->renderer->render($plan, $size === 'A3', $appearance === 'monochrome', meeting: $meeting, summaryOnly: $summaryOnly, brand: $brand);
        if ($archive) {
            return $this->archiveResponse($pdf, $filename.$brand->filenameSuffix().'.pdf', [$this->revisionFacts($plan, $date, $items ?? [], $summaryOnly)]);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => $disposition.'; filename="'.$filename.$brand?->filenameSuffix().'.pdf"',
        ]);
    }
}
