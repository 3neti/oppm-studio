<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\InitiativeData;
use App\Data\OppmData;
use App\Data\TimelineData;

class ChildEscalations
{
    /**
     * @param  array<string,int>  $counts
     * @return list<array{code:string,kind:string,title:string,action:string,owner:string}>
     */
    public function compare(OppmData $parent, int $row, OppmData $child, array $counts, int $period): array
    {
        $task = $parent->initiatives[$row - 1];
        $status = $task->status();
        $lead = $parent->header->project_leader;
        $owner = $child->header->project_leader;
        $done = $counts['complete'] ?? 0;
        $active = $counts['in_progress'] ?? 0;
        $open = $child->initiatives->count() - $done;
        $flags = [];
        $gap = match (true) {
            $status === 'complete' && $open > 0 => "Parent complete with $open child tasks open",
            $status !== 'complete' && $open === 0 => 'Child complete, parent still open',
            in_array($status, ['on_hold', 'not_started'], true) && $done + $active > 0 => ($status === 'on_hold' ? 'Parent on hold' : 'Parent not started').", child has $done done and $active underway",
            $status === 'in_progress' && $done + $active === 0 => 'Parent in progress without active or completed child tasks',
            default => null,
        };
        if ($gap) {
            $flags[] = ['code' => 'status', 'kind' => 'Mismatch', 'title' => $gap, 'action' => "Review Task $row status with $owner before changing it.", 'owner' => $lead];
        }

        $schedule = $this->schedule($parent->timeline, $task, $child->timeline);
        if ($schedule) {
            $flags[] = ['code' => 'schedule', 'kind' => 'Mismatch', 'title' => $schedule, 'action' => 'Agree on a delivery window or reduce scope.', 'owner' => $lead];
        }
        if ($period >= $child->timeline->horizon_months && $open > 0) {
            $flags[] = ['code' => 'deadline', 'kind' => 'Escalate', 'title' => "$open tasks open at the child deadline", 'action' => 'Provide a revised finish date and recovery plan.', 'owner' => $owner];
        }
        foreach ($child->dashboard() as $metric) {
            if ($metric['label'] !== 'Total received') {
                continue;
            }
            $unit = DashboardItemData::unit($metric['target']);
            $short = DashboardItemData::amount($metric['target']) - DashboardItemData::amount($metric['current']);
            if ($unit['currency'] && $short > 0) {
                $amount = DashboardItemData::prefix(true, $unit['currency_code'] ?? null).number_format($short);
                $flags[] = ['code' => 'funding', 'kind' => 'Escalate', 'title' => $amount.' below funding target', 'action' => 'Confirm the next draw and when it is needed.', 'owner' => $owner];
            }
        }
        $urgent = [];
        foreach ($child->risks as $risk) {
            if ($risk->status === 'immediate') {
                $urgent[] = $risk->id;
            }
        }
        if ($urgent) {
            $flags[] = ['code' => 'risks', 'kind' => 'Escalate', 'title' => 'Immediate risks · '.implode(', ', $urgent), 'action' => 'Review the responses below and agree on next steps.', 'owner' => $lead];
        }

        return $flags;
    }

    private function schedule(TimelineData $parent, InitiativeData $task, TimelineData $child): ?string
    {
        if ($parent->start_date && $child->start_date) {
            $due = $parent->dateFor($task->end_month, true);
            $finish = $child->dateFor($child->horizon_months, true);
            if ($finish->gt($due)) {
                return 'Child ends '.$finish->format('j M Y').', parent due '.$due->format('j M Y');
            }
            if ($child->dateFor(1)->lt($parent->dateFor($task->start_month))) {
                return 'Child starts before the parent task';
            }

            return null;
        }
        if ($parent->unit !== 'day' || $child->unit !== 'day' || $parent->period_days !== 1 || $child->period_days !== 1 || $parent->exclude_weekends !== $child->exclude_weekends) {
            return null;
        }
        $window = $task->end_month - $task->start_month + 1;
        $gap = $child->horizon_months - $window;

        return $gap > 0 ? "Child plan exceeds the $window-day window by $gap ".($gap === 1 ? 'day' : 'days') : null;
    }
}
