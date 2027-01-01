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

    /** @param list<array<string,mixed>> $original
     * @param  list<array<string,mixed>>  $current
     * @param  array<string,array{result:string,date:string}>  $before
     * @param  array<string,array{result:string,date:string}>  $results
     * @return list<array<string,string>>
     */
    public function boardActions(array $original, array $current, array $before, array $results, string $earlier, string $later): array
    {
        $existing = array_column($original, null, 'id');
        $actions = [];
        foreach ($current as $item) {
            $id = $item['id'];
            $new = ! isset($existing[$id]);
            $done = ($results[$id]['result'] ?? null) === 'Done';
            $reviewed = ($results[$id]['date'] ?? '') > $earlier;
            $pastDue = $item['due'] < $later;
            if (! $new && ! $reviewed && ($done || ! $pastDue || $item['due'] < $earlier)) {
                continue;
            }
            $actions[] = [
                'change' => $new ? 'New decision' : ($done ? 'Completed' : ($reviewed ? 'Carried forward' : 'Overdue')),
                'before' => $new ? 'Not recorded' : (($before[$id]['result'] ?? null) === 'Done' ? 'Completed' : ($item['due'] < $earlier ? 'Overdue' : 'Open')),
                'after' => $done ? 'Completed' : ($pastDue ? 'Overdue' : 'Open'),
                'decision' => $item['decision'], 'outcome' => $item['outcome'], 'action' => $item['action'], 'owner' => $item['owner'], 'due' => $item['due'],
            ];
        }

        return $actions;
    }

    /** @return list<array{label:string,baseline:string,current:string}> */
    public function sheetChanges(OppmData $start, OppmData $end): array
    {
        $changes = [];
        foreach (['project' => 'Project', 'project_leader' => 'Project leader', 'date' => 'Reporting date'] as $field => $label) {
            if ($start->header->{$field} !== $end->header->{$field}) {
                $changes[] = ['label' => $label, 'baseline' => $start->header->{$field}, 'current' => $end->header->{$field}];
            }
        }
        if ($start->wig() !== $end->wig()) {
            $changes[] = ['label' => 'Objective', 'baseline' => $start->wig(), 'current' => $end->wig()];
        }
        foreach (['initiatives', 'risks'] as $section) {
            $describe = function (OppmData $plan) use ($section): array {
                $rows = [];
                foreach ($plan->{$section} as $item) {
                    $text = $section === 'initiatives'
                        ? 'Periods '.$item->start_month.'–'.$item->end_month.' · '.'Filled '.(implode(', ', $item->completed_months) ?: 'none').' · '.str_replace('_', ' ', $item->status())
                        : implode(' · ', array_filter([$item->status, $item->owner, $item->review_day ? 'Review '.$item->review_day : null]));
                    $rows[$item->title][] = $text ?: 'Recorded';
                }

                return $rows;
            };
            $a = $describe($start);
            $b = $describe($end);
            foreach ($a + $b as $title => $_) {
                if (($a[$title] ?? null) !== ($b[$title] ?? null)) {
                    $changes[] = ['label' => $title, 'baseline' => implode(', ', $a[$title] ?? ['—']), 'current' => implode(', ', $b[$title] ?? ['—'])];
                }
            }
        }

        return $changes;
    }
}
