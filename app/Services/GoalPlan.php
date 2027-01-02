<?php

namespace App\Services;

use App\Data\TimelineData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

final class GoalPlan
{
    public function __construct(private PlanningService $planning, private StudioYaml $yaml, private StudioPlanBuilder $builder, private WorkPlanRenderer $renderer) {}

    /** @return array<string,mixed> */
    public function preview(string $input): array
    {
        $assessment = $this->planning->assess($input);
        $brief = $assessment['brief'];
        Validator::make($brief, [
            'start_date' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before:9997-01-01',
            'duration' => 'required|array',
            'project_leader' => 'required|string',
            'outcome.completion' => 'required|string',
            'outcome.measure' => 'required|string|max:18',
            'outcome.baseline' => 'required|integer',
            'outcome.target' => 'required|integer|gte:outcome.baseline',
        ])->validate();
        $research = $brief['discovery']['tasks'] ?? [];
        $timeline = $this->timeline($brief['start_date'], $brief['duration'], (bool) $research);
        $n = $timeline['periods'];
        $outcome = $brief['outcome'];
        $leader = $brief['project_leader'];
        $housing = ! isset($assessment['research_guidance']);
        $sales = (bool) preg_match('/^(?:(?:I|we) (?:want|need|plan|aim) to )?sell [0-9]/i', trim($brief['goal']));
        $software = (bool) preg_match('/\b(?:web app|web application|software)\b/i', $brief['goal']);
        $constraints = $brief['constraints'] ?? [];
        $blocked = in_array('approvals', $assessment['dependencies'], true);
        $gap = $assessment['feasibility']['shortfall'] ?? 0;
        $warnings = array_map(fn (array $q): string => $q['label'], array_filter($assessment['questions'], fn (array $q): bool => in_array($q['key'], $assessment['missing'], true)));
        $forecast = $gap ? "Capacity falls short by $gap units. Review staffing or timing before committing." : ($assessment['feasibility'] ? 'Check the projected output against actual delivery at each review.' : 'Capacity unverified. Check feasibility before committing to delivery.');
        if ($blocked) {
            $forecast = 'Approvals outstanding. '.$forecast;
        }
        $tasks = $housing ? [
            'Verify site access, approvals and funding before releasing lots',
            'Confirm crew output and sequence construction on approved lots',
            'Inspect completed units and record corrections',
            'Verify each unit against the completion rule and update the count',
        ] : [
            'Review available evidence and identify assumptions with a qualified reviewer',
            'Test the key assumption before committing resources',
            'Review findings and decide whether to proceed',
            'Verify the outcome against the agreed completion rule',
        ];
        if ($sales) {
            $tasks = ['Confirm inventory and define which orders count as sales', 'Prepare product posts and invite inquiries', 'Follow up with interested buyers and record confirmed orders', 'Reconcile payments and compare sales with the target'];
        } elseif ($software) {
            $tasks = ['Agree on release criteria and user journeys', 'Write acceptance tests and implement features in small increments', 'Run a pilot and resolve release blockers', 'Verify rollback, deploy and check release criteria'];
        }
        $review = max(1, (int) ceil($n / 4));
        $starts = [1, $review, max($review, (int) ceil($n / 2)), max(1, (int) ceil($n * 0.8))];
        $ends = [$review, max(1, (int) ceil($n * 0.8)), $n, $n];
        $initiatives = [];
        foreach ($tasks as $i => $title) {
            $initiatives[] = ['title' => $title, 'start' => $starts[$i], 'end' => $ends[$i], 'key_results' => [$i < 2 ? 'G1' : 'G2'], 'raci' => ['PL' => 'A/R']];
        }
        $stakeholders = [['code' => 'PL', 'name' => Str::limit($leader, 24, '')]];
        if ($research && isset($brief['discovery']['team'])) {
            $team = $brief['discovery']['team'];
            if ($team[0]['name'] !== $stakeholders[0]['name']) {
                throw ValidationException::withMessages(['team' => 'List the project leader first.']);
            }
            $stakeholders = $team;
        }
        $leaderCode = $stakeholders[0]['code'];
        $codes = [];
        foreach ($stakeholders as $member) {
            $key = Str::lower(trim($member['name']));
            if (isset($codes[$key])) {
                throw ValidationException::withMessages(['team' => 'Use distinct team names.']);
            }
            $codes[$key] = $member['code'];
        }
        if ($research) {
            $tasks = array_column($research, 'title');
            $initiatives = [];
            foreach ($research as $task) {
                $raci = [];
                foreach (['A', 'R', 'C', 'I'] as $role) {
                    $name = trim($task['owners'][$role] ?? '');
                    if ($name === '' && in_array($role, ['C', 'I'], true)) {
                        continue;
                    }
                    $key = Str::lower($name === '' ? $stakeholders[0]['name'] : $name);
                    if (! isset($codes[$key])) {
                        if (count($stakeholders) >= OppmYamlLoader::MAX_ROLES) {
                            throw ValidationException::withMessages(['owners' => 'Use up to eight people including the project leader.']);
                        }
                        $number = count($stakeholders);
                        while (in_array('P'.$number, $codes, true)) {
                            $number++;
                        }
                        $codes[$key] = 'P'.$number;
                        $stakeholders[] = ['code' => $codes[$key], 'name' => $name];
                    }
                    $code = $codes[$key];
                    if (isset($raci[$code]) && $role !== 'R') {
                        throw ValidationException::withMessages(['owners' => 'Only Responsible and Accountable can share a name on a task.']);
                    }
                    $raci[$code] = isset($raci[$code]) ? 'A/R' : $role;
                }
                $source = $brief['discovery']['sources'][$task['source'] - 1];
                $initiatives[] = [
                    'title' => $task['title'], 'start' => $task['start_month'], 'end' => $task['end_month'],
                    'key_results' => [$task['objective'] === 'readiness' ? 'G1' : 'G2'],
                    'raci' => $raci,
                    ...(isset($task['estimated_hours']) ? ['estimated_hours' => $task['estimated_hours']] : []),
                    'tor_references' => [Str::limit('S'.$task['source'].' · '.$source['title'], 80, '')],
                ];
            }
            $forecast = 'Research proposal only. Capacity unverified. Review evidence and permissions before proceeding.';
        }
        $root = [
            'header' => ['project' => Str::limit($brief['goal'], 64, ''), 'project_leader' => $leader, 'date' => "Day 1 of $n", 'wig' => ['text' => $brief['goal']]],
            'timeline' => $timeline,
            'key_results' => [
                ['id' => 'G1', 'short_label' => match (true) {
                    $housing => 'Release ready lots',$sales => 'Reach buyers',$software => 'Prepare release',default => 'Validate assumptions'
                }, 'target' => match (true) {
                    $housing => 'Verify access and permits',$sales => 'Verify stock and outreach',$software => 'Agree on acceptance tests',default => 'Record a review decision'
                }],
                ['id' => 'G2', 'short_label' => 'Verify outcomes', 'target' => Str::limit($outcome['completion'], 48, '')],
            ],
            'stakeholders' => $stakeholders,
            'initiatives' => $initiatives,
            'risks' => [[
                'id' => 'A', 'title' => $housing ? 'Approvals or available capacity may delay completion' : 'Unverified assumptions may change the plan',
                'status' => $blocked || $gap ? 'immediate' : 'pending',
                'target_or_threshold' => Str::limit($brief['risk_response'] ?? $constraints['approval_plan'] ?? $brief['research'] ?? 'Check evidence and capacity with the project lead before proceeding.', 110, ''),
                'review_day' => 1, 'objective_impact' => ['G1' => 'direct', 'G2' => 'indirect'], 'raci' => [$leaderCode => 'A/R'],
            ]],
            'dashboard' => [['label' => $outcome['measure'], 'current' => $outcome['baseline'], 'target' => $outcome['target']]],
            'execution' => ['outcome' => $outcome['measure'], 'lead_task' => 1],
            'summary' => ['Completion' => $this->note($outcome['completion']), 'Forecast' => $forecast, 'Review' => $this->note($brief['checkpoint'] ?? $brief['recovery'] ?? 'Set the first checkpoint with the project lead.')],
        ];
        if ($research) {
            $root['key_results'][0] = ['id' => 'G1', 'short_label' => 'Verify readiness', 'target' => 'Document a go or no-go decision'];
            $root['risks'][0]['target_or_threshold'] = Str::limit($brief['discovery']['reviewer'], 107);
            $root['summary']['Review'] = $this->note($brief['checkpoint'] ?? $brief['discovery']['uncertainty']);
        }
        if ($housing && isset($constraints['site'])) {
            $root['initiatives'][0]['tor_references'] = [Str::limit($constraints['site'], 80, '')];
        }
        if (isset($constraints['funding'])) {
            $root['initiatives'][0]['tor_references'][] = Str::limit($constraints['funding'], 80, '');
        }
        $yaml = Yaml::dump(['oppm' => $root], 12, 2);
        $plan = $this->builder->guestPlan($this->yaml->import($yaml));

        return ['yaml' => $yaml, 'elements' => $this->renderer->canvas($plan)->elements, 'timeline' => $timeline, 'forecast' => $forecast, 'open' => array_values($warnings), 'tasks' => $tasks, 'research_tasks' => $research];
    }

    private function note(string $text): string
    {
        return Str::limit(str_replace(['{', '}', "\r", "\n"], ' ', $text), 157);
    }

    /** @param array{value:int,unit:string} $duration
     * @return array<string,mixed>
     */
    private function timeline(string $date, array $duration, bool $monthly): array
    {
        $start = CarbonImmutable::parse($date);
        if ($monthly && $start->day !== 1) {
            throw ValidationException::withMessages(['start_date' => 'Choose the first day of a month for the proposed monthly schedule.']);
        }
        $value = $duration['value'];
        $until = match ($duration['unit']) {
            'day' => $start->addDays($value),
            'week' => $start->addWeeks($value),
            'month' => $start->addMonthsNoOverflow($value),
            'year' => $start->addYearsNoOverflow($value),
        };
        $end = $until->subDay();
        $months = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;
        $days = (int) $start->diffInDays($until);
        foreach (($monthly ? [TimelineData::MONTHLY] : [1, 3, 7, 14, TimelineData::MONTHLY]) as $size) {
            $count = $size === TimelineData::MONTHLY ? $months : (int) ceil($days / $size);
            if ($count <= OppmYamlLoader::MAX_PERIODS) {
                return ['unit' => 'day', 'relative' => false, 'periods' => $count, 'start_date' => $date, 'period_days' => $size, 'end_date' => $end->toDateString()];
            }
        }
        throw ValidationException::withMessages(['duration' => 'Choose a phase covering at most 36 calendar months.']);
    }
}
