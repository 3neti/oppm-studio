<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\OppmData;
use App\Data\RiskData;

class RiskCommentary
{
    public function forecastLine(RiskData $risk, OppmData $plan, int $today, bool $includeImpact = false): string
    {
        $names = array_column($plan->stakeholders(), 'name', 'code');
        $owners = [];
        $codes = [];
        foreach (['R', 'A'] as $role) {
            $assigned = array_keys(array_filter($risk->raci, fn (string $value): bool => in_array($role, explode('/', $value), true)));
            $namesForRole = array_map(fn (string $code): string => $names[$code] ?? $code, $assigned);
            $owners[] = ($assigned ? implode(', ', $namesForRole) : 'Unassigned')." ({$role})";
            $codes[] = ($assigned ? implode('/', $assigned) : 'Unassigned')." ({$role})";
        }
        $impacts = [];
        foreach (['direct', 'indirect'] as $impact) {
            $ids = array_keys($risk->objective_impact ?? [], $impact);
            if ($ids) {
                $impacts[] = ucfirst($impact).': '.implode(', ', $ids);
            }
        }
        $exposure = $includeImpact ? ($impacts ? implode(' · ', $impacts) : 'Impact unassigned').' · ' : '';
        if ($risk->status === 'resolved') {
            return 'Resolved · '.$exposure.implode(' · ', $owners).'.';
        }
        $day = $risk->review_day;
        $deadline = $day && $plan->timeline->start_date ? $plan->timeline->dateFor($day, true)->format('j M Y') : "Day {$day}";
        $timing = match (true) {
            $day === null => 'Date unassigned',
            $day < $today => "Overdue since {$deadline}",
            $day === $today => $plan->timeline->period_days > 1 ? "Due this period ({$deadline})" : "Due today ({$deadline})",
            default => "By {$deadline}",
        };
        $status = $risk->status === 'immediate' ? 'Urgent' : 'Pending';
        $action = trim($risk->target_or_threshold ?: $risk->title);
        $prefix = "{$status} · {$timing} · {$exposure}";
        $line = $prefix.implode(' · ', $owners).' — '.$action;

        return mb_strlen($line) <= 155 ? $line : $prefix.implode(' · ', $codes).' — '.$action;
    }

    public function describe(OppmData $data): string
    {
        $brief = $this->brief($data);

        return trim(implode(' ', [$brief['status'], ...$brief['actions'], $brief['exposure']]));
    }

    /** @return array{status: string, actions: list<string>, exposure: string} */
    public function brief(OppmData $data): array
    {
        $progress = [];
        $topics = [];
        foreach ($data->measures() as $measure) {
            $id = $measure['objective'] ?? null;
            if (! $id || $measure['current'] === null || $measure['target'] === null) {
                continue;
            }
            $topics[$id] = $measure['topic'];
            $target = DashboardItemData::amount($measure['target']);
            $actual = DashboardItemData::amount($measure['current']);
            if ($target > $actual) {
                $progress[$id] = $actual / $target;
            }
        }
        if ($topics === []) {
            return ['status' => 'Progress unconfirmed.', 'actions' => ['Review the risk register.'], 'exposure' => ''];
        }
        if ($progress === []) {
            return ['status' => 'All measured targets have been met.', 'actions' => ['Review the risk register before closing outstanding work.'], 'exposure' => ''];
        }

        asort($progress);
        foreach (['direct', 'indirect'] as $impact) {
            foreach ($progress as $id => $ratio) {
                $open = 0;
                foreach ($data->initiatives as $task) {
                    if (in_array($id, $task->key_results, true) && (! in_array($id, $task->completed_key_results, true)
                        || array_diff(range($task->start_month, $task->end_month), $task->completed_months))) {
                        $open++;
                    }
                }
                $risks = collect($data->risks->all())->filter(fn (RiskData $risk): bool => ($risk->objective_impact[$id] ?? null) === $impact);
                if (! $open || $risks->isEmpty()) {
                    continue;
                }

                $measure = ucfirst($topics[$id]);
                $percent = min(99.9, round($ratio * 100, 1));
                $work = $open === 1 ? '1 linked initiative remains open' : "{$open} linked initiatives remain open";
                $actions = $risks->map(fn (RiskData $risk): string => $this->reviewAction($risk, $data))->values()->all();
                $status = "{$measure} at {$percent}% of target. {$work}.";
                $exposure = '';
                foreach (array_keys($progress) as $other) {
                    if ($other !== $id && $risks->contains(fn (RiskData $risk): bool => ($risk->objective_impact[$other] ?? null) === 'indirect')) {
                        $exposure = ucfirst($topics[$other]).' may be affected.';
                        break;
                    }
                }

                return ['status' => $status, 'actions' => $actions, 'exposure' => $exposure];
            }
        }

        return ['status' => 'Dashboard targets remain open.', 'actions' => ['Check the risk links and initiative completion records before assigning a cause.'], 'exposure' => ''];
    }

    private function deadline(RiskData $risk, OppmData $data): string
    {
        if ($risk->review_initiative_id === null) {
            return '';
        }

        $task = collect($data->initiatives->all())->firstWhere('id', $risk->review_initiative_id);
        if ($task === null) {
            return ' (date unassigned)';
        }

        $month = $task->end_month;
        if ($risk->review_timing === 'next_open') {
            $remaining = array_diff(range($task->start_month, $month), $task->completed_months);
            if ($remaining === []) {
                return ' (review date needed)';
            }
            $month = min($remaining);
        }

        $period = strtoupper($data->timeline->unit[0]).$month;
        if (! $data->timeline->start_date) {
            return " by {$period}";
        }
        $date = $data->timeline->dateFor($month, true)->format('j M Y');

        return " by {$date} ({$period})";
    }

    private function reviewAction(RiskData $risk, OppmData $data): string
    {
        $topic = $risk->review_topic ?? $risk->title;
        $assignments = [];
        foreach (['R', 'A'] as $role) {
            $codes = [];
            foreach ($risk->raci as $code => $assignment) {
                if (in_array($role, explode('/', $assignment), true)) {
                    $codes[] = $code;
                }
            }
            $assignments[] = ($codes ? implode('/', $codes) : 'Unassigned')." ({$role})";
        }

        return "Review {$topic} ({$risk->id}){$this->deadline($risk, $data)} — ".implode(', ', $assignments).'.';
    }
}
