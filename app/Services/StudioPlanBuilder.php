<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\InitiativeData;
use App\Data\KeyResultData;
use App\Data\OppmData;
use App\Data\RiskData;
use App\Data\StageBandData;
use App\Data\StakeholderData;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\DataCollection;

class StudioPlanBuilder
{
    public function __construct(private RiskCommentary $commentary, private RiskNoteReview $noteReview) {}

    /** @param array<int|string,mixed> $draft */
    public static function payload(array $draft): string
    {
        return json_encode(['version' => StudioYaml::version(), 'changes' => array_filter($draft) ? $draft : []], JSON_THROW_ON_ERROR);
    }

    /** @param array<int|string,mixed> $draft */
    public function guestPlan(array $draft): OppmData
    {
        if (empty($draft['source'])) {
            throw ValidationException::withMessages(['snapshot' => 'The saved copy has no starting plan.']);
        }

        return $this->renderDraft(app(StudioPlanSchema::class)->baseline($draft['source']), $draft);
    }

    /** @param array<string,mixed> $draft */
    public function renderDraft(OppmData $plan, array $draft, bool $includeHidden = false): OppmData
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
            $this->applyDashboard($plan, $draft);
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

    /** @return list<string> */
    public function milestones(OppmData $plan): array
    {
        $labels = array_fill(0, $plan->timeline->horizon_months, '');
        foreach ($plan->timeline->stage_bands as $band) {
            $labels[$band->start_month - 1] = $band->label;
        }

        return $labels;
    }

    public function headerFields(OppmData $plan): array
    {
        return [
            'project' => $plan->project(),
            'project_leader' => $plan->header->project_leader,
            'day' => (int) sscanf($plan->header->date, 'Day %d')[0],
            'objective' => $plan->wig(),
        ];
    }

    private function applyDashboard(OppmData $plan, array $draft): void
    {
        $measures = $draft['dashboard'];
        $original = array_slice($plan->dashboard(), 0, 2);
        $items = [];
        foreach ($measures as $i => $values) {
            $prefix = DashboardItemData::prefix($values['currency'] ?? str_starts_with($plan->dashboard[$i]->target, '$'), $values['currency_code'] ?? null);
            $items[] = new DashboardItemData(
                $values['label'] ?? $plan->dashboard[$i]->label,
                $prefix.number_format($values['target']),
                $prefix.number_format($values['current']),
            );
        }
        $visible = array_filter($items, fn (int $i): bool => empty($measures[$i]['hidden']), ARRAY_FILTER_USE_KEY);
        $order = array_flip($draft['metricOrder'] ?? []);
        $visible = collect($visible)->sortBy(fn (DashboardItemData $item): int => $order[$item->label] ?? PHP_INT_MAX);
        $plan->dashboard = new DataCollection(DashboardItemData::class, $visible->values()->all());
        if (isset($draft['source'])) {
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
}
