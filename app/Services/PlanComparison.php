<?php

namespace App\Services;

use App\Data\OppmData;

class PlanComparison
{
    /** @return array{tasks:int,complete:int,squares:int} */
    public function progress(OppmData $plan): array
    {
        $complete = 0;
        $squares = 0;
        foreach ($plan->initiatives as $task) {
            $squares += count($task->completed_months);
            if ($task->status() === 'complete') {
                $complete++;
            }
        }

        return ['tasks' => $plan->initiatives->count(), 'complete' => $complete, 'squares' => $squares];
    }

    /**
     * @param  list<array{label:string,current:int,target:int,currency:bool}>  $metrics
     * @return array<string,array<string,array{label:string,value:int|float,unit:string}>>
     */
    private function indicators(OppmData $plan, array $metrics, bool $linked): array
    {
        $stats = $this->progress($plan);
        $groups = ['Progress' => [
            'tasks' => ['Total tasks', $stats['tasks']],
            'complete' => ['Completed tasks', $stats['complete']],
            'percent' => ['Tasks complete', 100 * $stats['complete'] / $stats['tasks'], 'percent'],
            'squares' => ['Filled timeline squares', $stats['squares']],
            'days' => ['Scheduled days', $plan->timeline->horizon_months],
        ]];
        if ($linked) {
            $received = $metrics[1]['current'];
            $budget = $metrics[1]['target'];
            $groups['Funding'] = [
                'budget' => ['Projected budget', $budget, 'usd'],
                'received' => ['Total received', $received, 'usd'],
                'funded' => ['Budget funded', 100 * $received / $budget, 'percent'],
                'gap' => ['Remaining funding', max(0, $budget - $received), 'usd'],
            ];
        }
        foreach ($metrics as $index => $metric) {
            if ($linked && $index === 1) {
                continue;
            }
            $unit = $metric['currency'] ? strtolower($metric['currency_code'] ?? 'USD') : 'count';
            $key = $unit.':'.$metric['label'];
            $groups['Dashboard'][$key] = [$metric['label'], $metric['current'], $unit];
            $groups['Dashboard targets'][$key] = [$metric['label'], $metric['target'], $unit];
        }
        $counts = array_count_values(array_column($plan->risks(), 'status'));
        $groups['Risks'] = [
            'immediate' => ['Immediate attention', $counts['immediate'] ?? 0],
            'pending' => ['Pending', $counts['pending'] ?? 0],
            'resolved' => ['Resolved', $counts['resolved'] ?? 0],
        ];
        $result = [];
        foreach ($groups as $section => $items) {
            foreach ($items as $key => $item) {
                $result[$section][$key] = ['label' => $item[0], 'value' => $item[1], 'unit' => $item[2] ?? 'count'];
            }
        }

        return $result;
    }

    /**
     * @param  list<array{label:string,current:int,target:int,currency:bool}>  $original
     * @param  list<array{label:string,current:int,target:int,currency:bool}>  $actual
     * @return array<string,list<array{label:string,unit:string,baseline:int|float|null,current:int|float|null,delta:int|float|null}>>
     */
    public function compare(OppmData $baseline, OppmData $current, array $original, array $actual, bool $linked): array
    {
        $start = $this->indicators($baseline, $original, $linked);
        $now = $this->indicators($current, $actual, $linked);
        $result = [];
        foreach ($start + $now as $section => $_) {
            foreach (($start[$section] ?? []) + ($now[$section] ?? []) as $key => $item) {
                $a = $start[$section][$key]['value'] ?? null;
                $b = $now[$section][$key]['value'] ?? null;
                if ($section === 'Dashboard targets' && $a === $b) {
                    continue;
                }
                $result[$section][] = [
                    'label' => $item['label'], 'unit' => $item['unit'], 'baseline' => $a, 'current' => $b,
                    'delta' => $a === null || $b === null ? null : round($b - $a, 1),
                ];
            }
        }

        return $result;
    }
}
