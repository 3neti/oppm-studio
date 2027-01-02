<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class PlanningService
{
    /** @return array<string,mixed> */
    public function assess(string $yaml): array
    {
        if (strlen($yaml) > 16384) {
            throw ValidationException::withMessages(['brief' => 'Brief exceeds 16 KiB.']);
        }
        try {
            $document = Yaml::parse($yaml, Yaml::PARSE_EXCEPTION_ON_ALIAS | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE, 8);
        } catch (ParseException) {
            throw ValidationException::withMessages(['brief' => 'Invalid brief YAML. Quote dates and avoid aliases.']);
        }

        $text = ['sometimes', 'required', 'string', 'max:240'];
        $validated = Validator::make(['document' => $document], [
            'document' => 'required|array:brief',
            'document.brief' => 'required|array:goal,outcome,duration,start_date,deadline,project_leader,constraints,checkpoint,risk_response,research,evidence,recovery,discovery',
            'document.brief.discovery' => 'sometimes|required|array:sources,questions,uncertainty,reviewer,focus,tasks,team',
            'document.brief.discovery.team' => 'sometimes|required|list|min:1|max:8',
            'document.brief.discovery.team.*' => 'array:name,code,role,capacity',
            'document.brief.discovery.team.*.name' => 'required|string|max:24|distinct:ignore_case',
            'document.brief.discovery.team.*.code' => 'required|string|distinct|regex:/^[A-Z][A-Z0-9]{0,2}$/D',
            'document.brief.discovery.team.*.capacity' => 'sometimes|required|array:basis,limit,from,to,monthly_hours|required_array_keys:basis,limit,from,to',
            'document.brief.discovery.team.*.capacity.basis' => 'sometimes|required|string|in:full-time,part-time',
            'document.brief.discovery.team.*.capacity.monthly_hours' => 'sometimes|required|integer:strict|between:1,744',
            'document.brief.discovery.team.*.capacity.limit' => 'sometimes|required|integer:strict|between:1,12',
            'document.brief.discovery.team.*.capacity.from' => 'sometimes|required|integer:strict|between:1,36',
            'document.brief.discovery.team.*.capacity.to' => 'sometimes|required|integer:strict|between:1,36|gte:document.brief.discovery.team.*.capacity.from',
            'document.brief.discovery.team.*.role' => 'sometimes|required|string|max:48',
            'document.brief.discovery.tasks' => 'sometimes|required|list|min:2|max:12',
            'document.brief.discovery.tasks.*' => 'required|array:title,start_month,end_month,source,rationale,objective,owners,estimated_hours',
            'document.brief.discovery.tasks.*.owners' => 'sometimes|array:R,A,C,I',
            'document.brief.discovery.tasks.*.owners.*' => 'required|string|max:24|regex:/^[^[:cntrl:]]+$/u',
            'document.brief.discovery.tasks.*.estimated_hours' => 'sometimes|required|integer:strict|between:1,26784',
            'document.brief.discovery.tasks.*.title' => 'required|string|max:100|distinct:ignore_case',
            'document.brief.discovery.tasks.*.start_month' => 'required|integer:strict|between:1,36',
            'document.brief.discovery.tasks.*.end_month' => 'required|integer:strict|between:1,36|gte:document.brief.discovery.tasks.*.start_month',
            'document.brief.discovery.tasks.*.objective' => 'required|string|in:readiness,outcome',
            'document.brief.discovery.tasks.*.source' => 'required|integer:strict|between:1,4',
            'document.brief.discovery.tasks.*.rationale' => 'required|string|max:240',
            'document.brief.discovery.focus' => 'sometimes|string|in:completion,evidence,research,checkpoint',
            'document.brief.discovery.sources' => 'required_with:document.brief.discovery|array|list|min:1|max:4',
            'document.brief.discovery.sources.*' => 'required|array:title,url,checked,finding',
            'document.brief.discovery.sources.*.title' => 'required|string|max:240',
            'document.brief.discovery.sources.*.url' => 'required|string|max:512|starts_with:https://|url:https',
            'document.brief.discovery.sources.*.checked' => 'required|string|date_format:Y-m-d',
            'document.brief.discovery.sources.*.finding' => 'required|string|max:240',
            'document.brief.discovery.questions' => 'required_with:document.brief.discovery|array|list|min:1|max:4',
            'document.brief.discovery.questions.*' => 'required|string|max:240',
            'document.brief.discovery.uncertainty' => 'required_with:document.brief.discovery|string|max:240',
            'document.brief.discovery.reviewer' => 'required_with:document.brief.discovery|string|max:240',
            'document.brief.goal' => 'required|string|max:180',
            'document.brief.outcome' => 'sometimes|required|array:measure,target,baseline,completion',
            'document.brief.outcome.measure' => 'sometimes|required|string|max:64',
            'document.brief.outcome.target' => 'sometimes|integer:strict|between:1,999999999',
            'document.brief.outcome.baseline' => 'sometimes|integer:strict|between:0,999999999',
            'document.brief.outcome.completion' => $text,
            'document.brief.duration' => 'sometimes|required|array:value,unit|required_array_keys:value,unit',
            'document.brief.duration.value' => 'sometimes|integer:strict|between:1,9999',
            'document.brief.duration.unit' => 'sometimes|string|in:day,week,month,year',
            'document.brief.start_date' => 'sometimes|string|date_format:Y-m-d',
            'document.brief.deadline' => 'sometimes|required|string|date_format:Y-m,Y-m-d',
            'document.brief.constraints.budget' => 'sometimes|required|array:amount,currency|required_array_keys:amount,currency',
            'document.brief.constraints.budget.amount' => ['sometimes', 'required', 'numeric:strict', 'min:0', 'max:999999999999999'],
            'document.brief.constraints.budget.currency' => 'sometimes|required|string|regex:/^[A-Z]{3}$/D',
            'document.brief.project_leader' => 'sometimes|required|string|max:36',
            'document.brief.constraints' => 'sometimes|required|array:site,approvals,approval_plan,capacity,funding,crews,units_per_crew_month,budget',
            'document.brief.constraints.approvals' => 'sometimes|string|in:ready,partial,pending',
            'document.brief.constraints.site' => $text,
            'document.brief.constraints.approval_plan' => $text,
            'document.brief.constraints.crews' => 'sometimes|integer:strict|between:0,99999',
            'document.brief.constraints.units_per_crew_month' => 'sometimes|integer:strict|between:0,99999',
            'document.brief.recovery' => $text,
            'document.brief.research' => $text,
            'document.brief.evidence' => $text,
            'document.brief.constraints.capacity' => $text,
            'document.brief.constraints.funding' => $text,
            'document.brief.checkpoint' => $text,
            'document.brief.risk_response' => $text,
        ])->validate();
        $brief = $validated['document']['brief'];
        if (isset($brief['start_date'],$brief['deadline']) && substr($brief['start_date'], 0, strlen($brief['deadline'])) > $brief['deadline']) {
            throw ValidationException::withMessages(['brief.deadline' => 'The deadline precedes the start date.']);
        }
        $goal = preg_replace('/\s+/u', ' ', trim($brief['goal']));
        $rules = json_decode(file_get_contents(resource_path('oppm/housing-goal.json')), true, flags: JSON_THROW_ON_ERROR);
        if (! preg_match('/'.$rules['pattern'].'/i', $goal, $match)) {
            return $this->discovery($brief);
        }
        if (isset($brief['discovery'])) {
            throw ValidationException::withMessages(['brief.discovery' => 'Research handoff is available in discovery mode.']);
        }
        $duration = ['value' => (int) $match[3] ?: 1, 'unit' => strtolower($match[4])];
        $target = (int) $match[1];
        $outcome = $brief['outcome'] ?? [];
        $measure = strtolower($match[2]);
        if (($outcome['target'] ?? $target) !== $target || strtolower($outcome['measure'] ?? $measure) !== $measure || ($brief['duration'] ?? $duration) != $duration) {
            throw ValidationException::withMessages(['brief.goal' => 'Reconcile the measure, target and duration with the goal.']);
        }
        $brief['outcome'] = ['measure' => $measure, 'target' => $target] + $outcome;
        $brief['duration'] = $duration;
        $constraints = $brief['constraints'] ?? [];
        $blocked = in_array($constraints['approvals'] ?? null, ['partial', 'pending'], true);
        $remaining = isset($outcome['baseline']) ? max(0, $target - $outcome['baseline']) : null;
        $unit = $duration['unit'];
        $periods = $duration['value'];
        if ($unit === 'year') {
            $periods *= 12;
            $unit = 'month';
        }

        $forecast = $unit === 'month' && isset($outcome['completion'], $remaining, $constraints['crews'], $constraints['units_per_crew_month'])
            ? $this->forecast($target, $remaining, $periods, $constraints['crews'], $constraints['units_per_crew_month']) : null;

        $questions = [];
        $missing = [];
        $answers = $brief + $outcome + $constraints;
        $catalog = json_decode(file_get_contents(resource_path('oppm/housing-questions.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog as $q) {
            if ($q['key'] === 'capacity' && in_array($duration['unit'], ['month', 'year'], true)) {
                foreach ([
                    ['key' => 'crews', 'label' => 'Available crews', 'prompt' => 'How many crews can work in parallel?', 'hint' => 'Count crews available throughout the delivery period. Leave open if unknown.'],
                    ['key' => 'units_per_crew_month', 'label' => 'Monthly output per crew', 'prompt' => 'How many units can one crew complete each month?', 'hint' => 'Use whole units meeting your completion rule. Verify the estimate against past work.'],
                ] as $input) {
                    $questions[] = $input;
                    if (! isset($constraints[$input['key']])) {
                        $missing[] = $input['key'];
                    }
                }

                continue;
            }
            if ($q['key'] === 'project_leader' && ($forecast['shortfall'] ?? 0) > 0) {
                $questions[] = ['key' => 'recovery', 'label' => 'Recovery option', 'prompt' => 'How would you address the '.$forecast['shortfall'].'-unit shortfall?', 'hint' => 'Choose an option to investigate. Your original target and schedule stay unchanged.', 'options' => array_merge($forecast['actions'], ['Review assumptions first'])];
                if (! isset($brief['recovery'])) {
                    $missing[] = 'recovery';
                }
            }
            $key = $q['key'];
            if ($key === 'approval_plan' && ! $blocked) {
                continue;
            }
            if ($key === 'baseline' && ($outcome['completion'] ?? null) === 'Signed handover') {
                $q['prompt'] = 'How many units already have a signed handover?';
            }
            $questions[] = $q;
            if (! isset($answers[$key])) {
                $missing[] = $key;
            }
        }

        return [
            'readiness' => match (true) {
                ($forecast['shortfall'] ?? 0) > 0 => 'shortfall',
                $blocked => 'blocked',
                $missing !== [] || ! $forecast => 'needs_evidence',
                default => 'review_capacity',
            },
            'feasibility' => $forecast,
            'brief' => $brief,
            'remaining' => $remaining,
            'required_pace' => $remaining === null ? null : ['value' => round($remaining / $periods, 2), 'unit' => $unit],
            'dependencies' => $blocked ? ['approvals'] : [],
            'missing' => $missing,
            'next_question' => collect($questions)->firstWhere('key', $missing[0] ?? null),
            'questions' => $questions,
        ];
    }

    /** @return array<string,mixed> */
    private function forecast(int $target, int $remaining, int $months, int $crews, int $rate): array
    {
        $capacity = $crews * $rate;
        $shortfall = max(0, $remaining - $capacity * $months);
        $projected = $target - $shortfall;
        $duration = $remaining === 0 ? 0 : ($capacity ? (int) ceil($remaining / $capacity) : null);
        $needed = $rate ? (int) ceil($remaining / ($rate * $months)) : null;
        $actions = [];
        if ($shortfall) {
            $actions[] = $needed ? "Increase to $needed crews at the stated rate. Confirm funding and site access." : 'Establish a positive delivery rate before estimating crew needs.';
            if ($duration) {
                $actions[] = "Extend the schedule to $duration months at current capacity.";
            }
            if ($projected) {
                $actions[] = "Revise the target to $projected units in $months months and defer $shortfall.";
            }
        }

        return ['monthly_capacity' => $capacity, 'projected_total' => $projected, 'shortfall' => $shortfall, 'months_needed' => $duration, 'crews_needed' => $needed, 'actions' => $actions,
            'assumption' => 'Assumes steady output and full access from the start. Check approvals, mobilization and funding before committing.'];
    }

    /** @param array<string,mixed> $brief
     * @return array<string,mixed>
     */
    private function discovery(array $brief): array
    {
        $questions = [
            ['key' => 'completion', 'label' => 'Outcome', 'prompt' => 'What observable result would count as success?', 'hint' => 'Describe what you want to learn or demonstrate and how you would recognize it.'],
            ['key' => 'evidence', 'label' => 'Evidence', 'prompt' => 'What evidence do you already have?', 'hint' => 'Separate confirmed observations and sources from estimates. Omit personal details.'],
            ['key' => 'research', 'label' => 'Research', 'prompt' => 'Which assumption needs checking first, and by whom?', 'hint' => 'Identify the question, relevant sources and qualified reviewer.'],
            ['key' => 'checkpoint', 'label' => 'First review', 'prompt' => 'When will you review the evidence and decide whether to proceed?', 'hint' => 'Choose a review point before committing to a delivery date.'],
        ];
        $report = $brief['discovery'] ?? null;
        if (isset($report['tasks'])) {
            $months = match ($brief['duration']['unit'] ?? null) {
                'month' => $brief['duration']['value'],
                'year' => 12 * $brief['duration']['value'],
                default => 0,
            };
            if (! $months || $months > 36 || empty($brief['outcome']['completion']) || count(array_unique(array_column($report['tasks'], 'objective'))) !== 2) {
                throw ValidationException::withMessages(['brief.discovery.tasks' => 'Confirm the outcome and a 1–36 month horizon. Include both readiness and outcome tasks.']);
            }
            foreach ($report['team'] ?? [] as $member) {
                if (($member['capacity']['to'] ?? 0) > $months) {
                    throw ValidationException::withMessages(['team' => 'Keep availability within the project months.']);
                }
            }
            foreach ($report['tasks'] as $i => $task) {
                if ($task['end_month'] > $months || ! isset($report['sources'][$task['source'] - 1])) {
                    throw ValidationException::withMessages(["brief.discovery.tasks.$i" => 'Use an existing source number and stay within the project horizon.']);
                }
            }
        }
        if ($report) {
            $position = array_search($report['focus'] ?? 'completion', array_column($questions, 'key'), true);
            $questions[$position]['prompt'] = $report['questions'][0];
            $questions[$position]['hint'] = 'Agent suggestion. '.$questions[$position]['hint'];
        }
        $known = $brief + ($brief['outcome'] ?? []);
        $open = array_values(array_filter($questions, fn (array $q): bool => ! isset($known[$q['key']])));

        return ['brief' => $brief, 'readiness' => $report ? 'review_required' : 'research_required', 'feasibility' => null, 'required_pace' => null, 'remaining' => null, 'dependencies' => ['evidence_review'], 'questions' => $questions, 'missing' => array_column($open, 'key'), 'next_question' => $open[0] ?? null,
            'research_guidance' => $report ? 'Research attached. Check the sources and assumptions with a qualified reviewer. Feasibility remains open.' : 'Ask an agent to check the key assumption against primary sources, cite dates and flag uncertainty. Seek qualified review for health or safety decisions. No research has been performed.'];
    }
}
