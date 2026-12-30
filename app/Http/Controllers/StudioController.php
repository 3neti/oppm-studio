<?php

namespace App\Http\Controllers;

use App\Data\DashboardItemData;
use App\Data\InitiativeData;
use App\Data\KeyResultData;
use App\Data\OppmData;
use App\Data\RiskData;
use App\Data\StageBandData;
use App\Data\StakeholderData;
use App\Http\Requests\StudioCreateRequest;
use App\Http\Requests\StudioDashboardRequest;
use App\Http\Requests\StudioDraftRequest;
use App\Http\Requests\StudioForecastRequest;
use App\Http\Requests\StudioHeaderRequest;
use App\Http\Requests\StudioObjectiveRequest;
use App\Http\Requests\StudioPdfRequest;
use App\Http\Requests\StudioPeriodRequest;
use App\Http\Requests\StudioProgressRequest;
use App\Http\Requests\StudioRemoveObjectiveRequest;
use App\Http\Requests\StudioRemoveRiskRequest;
use App\Http\Requests\StudioRemoveTaskRequest;
use App\Http\Requests\StudioReorderRequest;
use App\Http\Requests\StudioRiskRequest;
use App\Http\Requests\StudioRoleRequest;
use App\Http\Requests\StudioRolesRequest;
use App\Http\Requests\StudioSummaryRequest;
use App\Http\Requests\StudioTaskRequest;
use App\Http\Requests\StudioTimelineRequest;
use App\Http\Requests\StudioUpdateRequest;
use App\Http\Requests\StudioYamlRequest;
use App\Services\OppmYamlLoader;
use App\Services\PlanComparison;
use App\Services\ProjectNoteReview;
use App\Services\RiskCommentary;
use App\Services\RiskNoteReview;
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
use Spatie\LaravelData\DataCollection;

class StudioController extends Controller
{
    private const SAMPLE = StudioYaml::SAMPLE;

    private const DRAFT = 'studio.task7.day3';

    private const UNDO = self::DRAFT.'_undo';

    private const REDO = self::DRAFT.'_redo';

    public function __construct(private OppmYamlLoader $loader, private WorkPlanRenderer $renderer, private RiskCommentary $commentary, private RiskNoteReview $noteReview, private ProjectNoteReview $projectReview)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function baseline(): OppmData
    {
        $source = session(self::DRAFT.'.source');

        return $source ? app(StudioPlanSchema::class)->baseline($source) : $this->loader->load(resource_path(self::SAMPLE));
    }

    private function sample(bool $includeHidden = false): OppmData
    {
        return $this->renderDraft($this->baseline(), session(self::DRAFT, []), $includeHidden);
    }

    /** @param array<string,mixed> $draft */
    private function renderDraft(OppmData $plan, array $draft, bool $includeHidden = false): OppmData
    {
        $plan->presentation['baseline_milestones'] = $this->milestones($plan);
        $risks = [];
        $contexts = [];
        foreach (($draft['riskOrder'] ?? range(0, OppmYamlLoader::MAX_RISKS - 1)) as $index) {
            $risk = $plan->risks[$index] ?? new RiskData($draft['riskIds'][$index], '');
            $fields = $draft['risks'][$index] ?? [];
            $heading = 'Risk '.$risk->id;
            if (preg_match('/^By Day (\d+),/', $plan->summary[$heading] ?? '', $match)) {
                $risk->review_day = (int) $match[1];
            }
            if (isset($fields['removed'])) {
                unset($plan->summary[$heading], $plan->presentation['summary_status'][$heading]);

                continue;
            }
            $contexts[$heading] = $fields['note_context'] ?? $this->noteReview->context($risk->toArray(), $plan);
            unset($fields['note_context']);
            $risks[] = $risk;
            if (isset($fields['summary'])) {
                $plan->summary[$heading] = $fields['summary'];
            }
            if (isset($fields['summary']) && ! isset($fields['manual_forecast'])) {
                $risk->manual_forecast = true;
            }
            unset($fields['summary']);
            foreach ($fields as $field => $value) {
                $risk->{$field} = $value;
            }
            if (isset($plan->summary[$heading])) {
                $plan->presentation['summary_status'][$heading] = match ($risk->status) {
                    'resolved' => 'complete',
                    'pending' => 'in_progress',
                    'immediate' => 'on_hold',
                };
            }
        }
        $plan->risks = new DataCollection(RiskData::class, $risks);
        if (isset($draft['dashboard'])) {
            $this->applyDashboard($plan, $draft['dashboard']);
        }
        if (isset($draft['notes']['Progress'])) {
            $plan->summary['Progress'] = rtrim(explode('. ', $plan->summary['Progress'], 2)[0], '.').'. '.$draft['notes']['Progress'];
        }
        if (($draft['notes']['Startup'] ?? '') !== '') {
            $plan->summary['Startup'] .= ' '.$draft['notes']['Startup'];
        }
        foreach ($draft['customForecasts'] ?? [] as $heading => $entry) {
            $plan->summary[$heading] = $entry['note'];
            $plan->presentation['summary_status'][$heading] = $entry['status'];
        }
        if (! $includeHidden) {
            foreach ($draft['hiddenForecasts'] ?? [] as $heading) {
                unset($plan->summary[$heading]);
            }
        }
        if (isset($draft['forecastOrder'])) {
            $positions = array_flip($draft['forecastOrder']);
            uksort($plan->summary, fn (string $a, string $b): int => ($positions[$a] ?? PHP_INT_MAX) <=> ($positions[$b] ?? PHP_INT_MAX));
        }
        $objectives = [];
        foreach (($draft['objectiveOrder'] ?? range(0, OppmYamlLoader::MAX_OBJECTIVES - 1)) as $index) {
            $objective = $plan->key_results[$index] ?? new KeyResultData($draft['objectiveIds'][$index], '', '');
            $fields = $draft['objectives'][$index] ?? null;
            if (isset($fields['removed'])) {
                continue;
            }
            if ($fields !== null) {
                $objective->short_label = $fields['short_label'];
                $objective->target = $fields['target'];
            }
            $objectives[] = $objective;
        }
        $plan->key_results = new DataCollection(KeyResultData::class, $objectives);
        if (isset($draft['roster'])) {
            $plan->stakeholders = new DataCollection(StakeholderData::class, $draft['roster']);
        }
        foreach ($plan->stakeholders as $role) {
            $role->name = $draft['names'][$role->code] ?? $role->name;
        }
        if (isset($draft['milestones'])) {
            $plan->timeline->horizon_months = count($draft['milestones']);
        }
        if (isset($draft['header'])) {
            $header = $draft['header'];
            $plan->header->project = $header['project'];
            $plan->header->project_leader = $header['project_leader'];
            $plan->header->date = 'Day '.$header['day'].' of '.$plan->timeline->horizon_months;
            $plan->header->wig->text = $header['objective'];
        }
        if (isset($draft['milestones'])) {
            $bands = [];
            foreach ($draft['milestones'] as $index => $label) {
                if ($label !== '') {
                    $bands[] = new StageBandData($label, $index + 1, $index + 1);
                }
            }
            $plan->timeline->stage_bands = new DataCollection(StageBandData::class, $bands);
        }
        $tasks = [];
        foreach (($draft['order'] ?? range(0, $plan->initiatives->count() - 1)) as $key) {
            $progress = $draft[$key] ?? [];
            $task = $plan->initiatives[$key] ?? new InitiativeData(...$progress['plan']);
            foreach ($progress['plan'] ?? [] as $field => $value) {
                $task->{$field} = $value;
            }
            if ($progress !== []) {
                $task->recordAccomplishments($progress['days'] ?? $task->completed_months);
            }
            $tasks[] = $task;
        }
        $plan->initiatives = new DataCollection(InitiativeData::class, $tasks);

        $today = $this->headerFields($plan)['day'];
        foreach ($plan->risks as $risk) {
            $heading = 'Risk '.$risk->id;
            if (isset($plan->summary[$heading])) {
                $plan->presentation['note_warnings'][$heading] = $this->noteReview->warnings(
                    $plan->summary[$heading], $contexts[$heading], $this->noteReview->context($risk->toArray(), $plan), $plan->stakeholders()
                );
                $line = $this->commentary->forecastLine($risk, $plan, $today, includeImpact: isset($draft['source']));
                $plan->presentation['risk_commentary'][$heading] = $line;
                if (! $risk->manual_forecast) {
                    $plan->presentation['live_forecasts'][$heading] = $line;
                }
            }
        }

        return $plan;
    }

    public function __invoke(PlanComparison $comparison): InertiaResponse
    {
        $plan = $this->sample();

        $draft = array_filter(session(self::DRAFT, [])) !== [] ? session(self::DRAFT) : [];
        $payload = $this->draftPayload();
        $baseline = $this->baseline();
        $measures = $this->editorMeasures($plan);

        return Inertia::render('Studio', [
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
            'header' => $this->headerFields($plan),
            'milestones' => $this->milestones($plan),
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
        $milestones = $this->milestones($plan);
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

    /** @return list<string> */
    private function milestones(OppmData $plan): array
    {
        $labels = array_fill(0, $plan->timeline->horizon_months, '');
        foreach ($plan->timeline->stage_bands as $band) {
            $labels[$band->start_month - 1] = $band->label;
        }

        return $labels;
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
        $labels = $this->milestones($plan);
        $header = $this->headerFields($plan);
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
        $labels = $this->milestones($plan);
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
        $header = $this->headerFields($plan);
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
        if ($labels !== $this->milestones($plan)) {
            $this->remember(self::UNDO, 'milestones', 'Edit timeline milestones');
            session()->forget(self::REDO);
            session()->put(self::DRAFT.'.milestones', $labels);
        }

        return to_route('studio');
    }

    private function headerFields(OppmData $plan): array
    {
        return [
            'project' => $plan->project(),
            'project_leader' => $plan->header->project_leader,
            'day' => (int) sscanf($plan->header->date, 'Day %d')[0],
            'objective' => $plan->wig(),
        ];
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
        if ($fields != $this->headerFields($plan)) {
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
                session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->milestones($plan));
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
                    session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->milestones($plan));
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
            session()->put(self::DRAFT.'.noteMilestones.'.$heading, $this->milestones($plan));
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

    private function applyDashboard(OppmData $plan, array $measures): void
    {
        $original = array_slice($plan->dashboard(), 0, 2);
        $items = [];
        foreach ($measures as $i => $values) {
            $prefix = ($values['currency'] ?? str_starts_with($plan->dashboard[$i]->target, '$')) ? '$' : '';
            $items[] = new DashboardItemData(
                $values['label'] ?? $plan->dashboard[$i]->label,
                $prefix.number_format($values['target']),
                $prefix.number_format($values['current']),
            );
        }
        $visible = array_filter($items, fn (int $i): bool => empty($measures[$i]['hidden']), ARRAY_FILTER_USE_KEY);
        $order = array_flip(session(self::DRAFT.'.metricOrder', []));
        $visible = collect($visible)->sortBy(fn (DashboardItemData $item): int => $order[$item->label] ?? PHP_INT_MAX);
        $plan->dashboard = new DataCollection(DashboardItemData::class, $visible->values()->all());
        if (session()->has(self::DRAFT.'.source')) {
            return;
        }
        [$startup, $funding] = $items;
        if ($original === [$startup->toArray(), $funding->toArray()]) {
            return;
        }
        $received = $measures[1]['current'];
        $budget = $measures[1]['target'];
        $percent = round(100 * $received / $budget, 1);
        $balance = $received < $budget ? 'Request the remaining $'.number_format($budget - $received).' as needed.' : 'Budget fully funded.';
        $plan->summary['Startup'] = "Startup cash {$startup->current}. Total received {$funding->current} ({$percent}% of {$funding->target}). {$balance}";
        $plan->presentation['summary_status']['Startup'] = $measures[0]['current'] >= $measures[0]['target'] ? 'complete' : 'in_progress';
    }

    private function dashboardRows(OppmData $plan): array
    {
        return array_map(fn (array $item): array => [
            'label' => $item['label'],
            'current' => (int) DashboardItemData::amount($item['current']),
            'target' => (int) DashboardItemData::amount($item['target']),
            'currency' => str_starts_with($item['target'], '$'),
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
            $values[] = ['label' => $label, 'current' => (int) $row['current'], 'target' => (int) $row['target'], 'currency' => $currency, 'hidden' => $hidden];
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

        return json_encode(['version' => $this->draftVersion(), 'changes' => array_filter($draft) ? $draft : []], JSON_THROW_ON_ERROR);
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
        $update = $service->prepare($plan, $changes, $this->editorMeasures($plan), $this->taskOrder($plan), array_values($this->visibleRiskSlots()), $this->headerFields($plan)['day'], ! session()->has(self::DRAFT.'.source'));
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

    private function draftVersion(): string
    {
        return self::DRAFT.'.v1.'.hash_file('sha256', resource_path(self::SAMPLE));
    }

    public function restoreDraft(StudioDraftRequest $request): RedirectResponse
    {
        try {
            $data = json_decode(Crypt::decryptString($request->validated('snapshot')), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $data = null;
        }
        if (($data['version'] ?? null) !== $this->draftVersion() || ! is_array($data['changes'] ?? null)) {
            throw ValidationException::withMessages(['snapshot' => 'This copy is damaged or belongs to another sample version. Your session is unchanged.']);
        }

        return $this->replaceDraft($data['changes']);
    }

    public function exportYaml(StudioYaml $yaml): Response
    {
        $filename = session()->has(self::DRAFT.'.source') ? 'studio-plan.yaml' : 'fastrac-task-7.yaml';

        return response($yaml->export($this->sample(), session(self::DRAFT, [])), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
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
        $plan = $this->renderDraft($schema->baseline($draft['source']), $draft);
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

    public function reset(): RedirectResponse
    {
        session()->forget([self::DRAFT, self::UNDO, self::REDO]);

        return to_route('studio');
    }

    private function pdfName(OppmData $plan): string
    {
        $project = Str::slug(preg_replace('/\bDay\s+\d+\s+simulation$/i', 'simulation', $plan->project())) ?: 'oppm';
        $day = $this->headerFields($plan)['day'];

        return Str::limit($project, 80, '')."-day-{$day}";
    }

    public function pdf(StudioPdfRequest $request): Response
    {
        if ($request->has('revision') && $request->validated('revision') !== hash('sha256', $this->draftPayload())) {
            abort(409, 'The session changed. Refresh Studio before exporting.');
        }
        $plan = $this->sample();
        $size = $request->validated('size', 'A4');
        $appearance = $request->validated('appearance', 'color');
        $filename = $request->validated('filename', $this->pdfName($plan).'-'.$size.'-'.$appearance);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($this->renderer->render($plan, $size === 'A3', $appearance === 'monochrome'), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'.pdf"',
        ]);
    }
}
