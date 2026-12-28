<?php

namespace App\Services;

use App\Data\OppmData;
use App\Data\RiskData;
use Carbon\CarbonImmutable;

class HptfRiskCommentary
{
    private const MEASURES = [
        'KR2' => ['capital commitments', 'Committed Capital', 'Target Capital'],
        'KR3' => ['production', 'Units Completed', 'Target Units'],
        'KR4' => ['takeouts', 'Takeouts Completed', 'Takeout Target'],
        'KR5' => ['investor repayment', 'Investor Repayment', 'Investor Repayment'],
    ];

    public function describe(OppmData $data): string
    {
        $brief = $this->brief($data);

        return trim(implode(' ', [$brief['status'], ...$brief['actions'], $brief['exposure']]));
    }

    /** @return array{status: string, actions: list<string>, exposure: string} */
    public function brief(OppmData $data): array
    {
        $items = collect($data->dashboard())->keyBy('label');
        $progress = [];
        foreach (self::MEASURES as $id => [, $actualKey, $targetKey]) {
            $target = $this->amount($items[$targetKey]['target']);
            $actual = $this->amount($items[$actualKey]['current']);
            if ($target > $actual) {
                $progress[$id] = $actual / $target;
            }
        }
        if ($progress === []) {
            return ['status' => 'All four dashboard targets have been met.', 'actions' => ['Review the risk register before closing outstanding work.'], 'exposure' => ''];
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

                $measure = ucfirst(self::MEASURES[$id][0]);
                $percent = min(99.9, round($ratio * 100, 1));
                $work = $open === 1 ? '1 linked initiative remains open' : "{$open} linked initiatives remain open";
                $actions = $risks->map(fn (RiskData $risk): string => $this->reviewAction($risk, $data))->values()->all();
                $status = "{$measure} at {$percent}% of target. {$work}.";
                $exposure = '';
                foreach (array_keys($progress) as $other) {
                    if ($other !== $id && $risks->contains(fn (RiskData $risk): bool => ($risk->objective_impact[$other] ?? null) === 'indirect')) {
                        $exposure = ucfirst(self::MEASURES[$other][0]).' may be affected.';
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

        if (! $data->timeline->start_date) {
            return " by M{$month}";
        }

        $date = CarbonImmutable::parse($data->timeline->start_date)->startOfMonth()
            ->addMonths($month - 1)->endOfMonth()->format('j M Y');

        return " by {$date} (M{$month})";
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

    private function amount(string $value): float
    {
        return (float) str_replace(['PHP', ',', '%'], '', $value);
    }
}
