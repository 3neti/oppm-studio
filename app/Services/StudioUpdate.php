<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\OppmData;
use Illuminate\Validation\ValidationException;

class StudioUpdate
{
    /** @param array{revision:string,changes:list<array{ref:string,value:mixed}>} $proposal */
    public function proof(array $proposal): string
    {
        return hash_hmac('sha256', 'studio-update-v1:'.json_encode($proposal, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    /**
     * @param  list<array{ref:string,value:mixed}>  $changes
     * @param  list<array{label:string,current:int,target:int,currency:bool}>  $measures
     * @param  list<int>  $taskSlots
     * @param  list<int>  $riskSlots
     * @return array{rows:list<array<string,string>>,writes:array<int|string,mixed>}
     */
    public function prepare(OppmData $plan, array $changes, array $measures, array $taskSlots, array $riskSlots, int $today, bool $linked): array
    {
        $rows = [];
        $writes = [];
        foreach ($changes as ['ref' => $ref,'value' => $value]) {
            [$type,$position] = explode('-', $ref);
            $index = (int) $position - 1;
            $warning = '';
            if ($type === 'task') {
                $task = $plan->initiatives[$index] ?? null;
                if (! $task || $task->on_hold || ! is_array($value) || ! array_is_list($value) || count($value) > 36 || array_filter($value, fn ($day) => ! is_int($day) || $day < $task->start_month || $day > $task->end_month)) {
                    $this->invalid("$ref needs a list of scheduled days on an active task.");
                }
                $new = array_diff($value, $task->completed_months);
                if (! $new || count(array_unique($value)) !== count($value)) {
                    $this->invalid("$ref needs distinct days including new work.");
                }
                $days = array_unique([...$task->completed_months, ...$value]);
                sort($days);
                sort($new);
                $total = $task->end_month - $task->start_month + 1;
                $label = "Task $position · ".$task->title;
                $before = count($task->completed_months)." of $total days";
                $added = count($new) === 1 ? 'Day '.$new[0] : 'Days '.($new === range(min($new), max($new)) ? min($new).'–'.max($new) : implode(', ', $new));
                $after = count($days)." of $total days · Mark ".$added;
                if (count($days) === $total) {
                    $after .= ' · Complete';
                }
                if (max($new) > $today) {
                    $warning = "Includes work scheduled after Day $today. Confirm early completion.";
                }
                $writes[(string) $taskSlots[$index].'.days'] = $days;
            } elseif ($type === 'risk') {
                $risk = $plan->risks[$index] ?? null;
                if (! $risk || ! in_array($value, ['resolved', 'pending', 'immediate'], true) || $value === $risk->status) {
                    $this->invalid("$ref needs a different valid risk status.");
                }
                $label = "Risk {$risk->id} · {$risk->title}";
                $before = ucfirst($risk->status);
                $after = ucfirst($value);
                $writes['risks.'.$riskSlots[$index].'.status'] = $value;
            } else {
                $metric = $plan->dashboard[$index] ?? null;
                if (! $metric || ! is_int($value) || $value < 0 || $value > 999999999) {
                    $this->invalid("$ref needs a visible metric and a nonnegative whole number up to 999999999.");
                }
                $slot = array_search($metric->label, array_column($measures, 'label'), true);
                if ($slot === false || ($linked && $slot === 0)) {
                    $this->invalid('Use Total received for receipts. Startup cash is fixed in AI Update.');
                }
                $current = $measures[$slot]['current'];
                if ($value === $current || ($linked && $slot === 1 && $value < $measures[0]['current'])) {
                    $this->invalid("$ref needs a changed actual that respects startup funding.");
                }
                $label = $metric->label;
                $unit = DashboardItemData::prefix($measures[$slot]['currency'], $measures[$slot]['currency_code'] ?? null);
                $before = $unit.number_format($current);
                $after = $unit.number_format($value).' of '.$unit.number_format($measures[$slot]['target']);
                if ($linked && $slot === 1) {
                    $budget = $measures[$slot]['target'];
                    $after .= ' · '.round(100 * $value / $budget, 1).'% funded · $'.number_format(max(0, $budget - $value)).' remaining';
                }
                if ($value < $current) {
                    $warning = 'This reduces the recorded actual.';
                }
                $measures[$slot]['current'] = $value;
                $writes['dashboard'] = $measures;
            }
            $rows[] = compact('ref', 'label', 'before', 'after', 'warning');
        }

        return compact('rows', 'writes');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['proposal' => $message]);
    }
}
