<?php

namespace App\Services;

use App\Data\OppmData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class ProvisionalPlan
{
    public function __construct(private PlanningService $planning, private StudioPlanSchema $schema) {}

    /** @return array<string,mixed> */
    public function proposal(string $briefYaml, string $proposalYaml, bool $reviewed = false): array
    {
        $brief = $this->planning->assess($briefYaml)['brief'];
        $duration = $brief['duration'] ?? [];
        $months = match ($duration['unit'] ?? null) {
            'year' => $duration['value'] * 12,
            'month' => $duration['value'],
            default => 0,
        };
        $completion = $brief['outcome']['completion'] ?? null;
        if (! isset($brief['discovery']) || ! $completion || $months < 1 || $months > 36) {
            throw ValidationException::withMessages(['brief' => 'Attach research, define success and choose a horizon of 1 to 36 months.']);
        }
        try {
            $document = Yaml::parse($proposalYaml, Yaml::PARSE_EXCEPTION_ON_ALIAS | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE, 10);
        } catch (ParseException) {
            throw ValidationException::withMessages(['proposal' => 'Invalid proposal YAML. Avoid aliases and quote special characters.']);
        }
        $validated = Validator::make(['document' => $document], [
            'document' => 'required|array:proposal',
            'document.proposal' => 'required|array:goal,completion,months,project,key_results,stakeholders,initiatives,risks,dashboard,execution,review,gate',
            'document.proposal.goal' => 'required|string',
            'document.proposal.completion' => 'required|string|max:145',
            'document.proposal.months' => 'required|integer:strict',
            'document.proposal.project' => 'required|string|max:48',
            'document.proposal.review' => ($reviewed ? 'sometimes|' : '').'required|string|max:114',
            'document.proposal.gate' => ($reviewed ? 'sometimes|' : '').'required|string|max:114',
            'document.proposal.risks' => ($reviewed ? 'present' : 'required').'|list',
            'document.proposal.risks.*.status' => 'required|in:pending',
            'document.proposal.initiatives.*.completed_periods' => 'prohibited',
            'document.proposal.dashboard.*.current' => 'required|integer:strict|in:0',
            'document.proposal.execution.checkpoints' => ($reviewed ? 'present' : 'required').'|list|max:12',
            'document.proposal.execution.checkpoints.*.period' => 'required|integer:strict|min:1|max:36',
            'document.proposal.execution.leads' => ($reviewed ? 'present' : 'required').'|list|max:3',
            'document.proposal.execution' => 'required|array:outcome,leads,checkpoints|required_array_keys:outcome,leads,checkpoints',
        ])->validate();
        $p = $validated['document']['proposal'];
        if ($p['goal'] !== $brief['goal'] || $p['completion'] !== $completion || $p['months'] !== $months) {
            throw ValidationException::withMessages(['proposal' => 'Keep the confirmed goal, outcome and duration unchanged.']);
        }

        return $p;
    }

    /** @param array<string,mixed> $p
     * @return array<string,mixed>
     */
    private function root(array $p): array
    {
        $months = $p['months'];
        $completion = $p['completion'];
        $root = collect($p)->only(['key_results', 'stakeholders', 'initiatives', 'risks', 'dashboard', 'execution'])->all();
        $root['header'] = ['project' => 'DRAFT | '.$p['project'], 'project_leader' => 'Unassigned', 'date' => "Day 1 of $months", 'wig' => ['text' => "CONFIRMED  |  $completion  /  $months months"]];
        // Validate links and period indices with the independent plan contract before labeling relative months.
        $root['timeline'] = ['unit' => 'day', 'relative' => true, 'periods' => $months];
        foreach (array_unique(array_column($p['execution']['checkpoints'], 'period')) as $period) {
            $root['timeline']['stage_bands'][] = ['label' => 'Check', 'start' => $period, 'end' => $period];
        }

        return $root;
    }

    /** @param array<string,mixed> $p */
    public function dayZero(array $p, string $month, string $leader): string
    {
        $root = $this->root($p);
        $start = CarbonImmutable::parse($month.'-01');
        $root['timeline']['relative'] = false;
        $root['timeline']['start_date'] = $start->toDateString();
        $root['timeline']['end_date'] = $start->addMonths($p['months'] - 1)->endOfMonth()->toDateString();
        $root['timeline']['period_days'] = 31;
        $root['header']['project'] = $p['project'];
        $root['header']['project_leader'] = $leader;
        $root['header']['wig']['text'] = $p['completion'].' / '.$p['months'].' months';
        $root['summary'] = array_filter(['First review' => $p['review'] ?? null, 'Decision' => $p['gate'] ?? null]);
        if (! $root['summary']) {
            unset($root['summary']);
        }
        foreach ($root['initiatives'] as $i => $task) {
            if (empty($task['key_results'])) {
                throw ValidationException::withMessages(['review' => 'Assign an objective to task '.($i + 1).'.']);
            }
        }
        $document = ['oppm' => $root];
        $this->schema->draft($document);

        return Yaml::dump($document, 12, 2);
    }

    /** @param array<string,mixed> $p */
    public function preview(array $p): OppmData
    {
        $months = $p['months'];
        $root = $this->root($p);
        $this->schema->draft(['oppm' => $root]);
        $plan = $this->schema->baseline($root);
        $plan->timeline->unit = 'month';
        $plan->header->date = 'Not set';
        foreach ($plan->dashboard as $metric) {
            $metric->current = null;
        }
        $plan->summary = [
            'Confirmed' => "Outcome and $months-month horizon only. Start date, funding and accountable people remain open.",
            'AI proposal' => 'Tasks, milestones, roles, risks and targets await review. No actuals have been reported.',
            'First review' => $p['review'],
            'Decision' => $p['gate'],
        ];
        $plan->presentation['summary_status'] = ['Confirmed' => 'complete', 'AI proposal' => 'in_progress', 'First review' => 'in_progress', 'Decision' => 'on_hold'];
        $plan->presentation['provisional'] = true;

        return $plan;
    }
}
