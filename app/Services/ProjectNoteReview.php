<?php

namespace App\Services;

use App\Data\InitiativeData;
use App\Data\OppmData;

class ProjectNoteReview
{
    /**
     * @param  list<array{current:int,target:int}>  $measures
     * @param  list<string>  $milestones
     * @param  list<string>  $previous
     * @return array{warnings:list<string>,suggestion:?string}
     */
    public function review(string $note, OppmData $plan, array $measures, array $milestones, array $previous): array
    {
        $warnings = [];
        $suggestion = $note;
        $received = $measures[1]['current'] ?? 0;
        $budget = $measures[1]['target'] ?? 1;
        $counts = array_count_values(array_map(fn (InitiativeData $task): string => $task->status(), $plan->initiatives->all()));
        $total = $plan->initiatives->count();
        $complete = $counts['complete'] ?? 0;
        $money = '\$(?:\d{1,3}(?:,\d{3})+|\d+)(?![\w]|[.,]\d)';
        $claim = '(?:^|[.;]\s+|,\s+)(?:currently\s+)?\K';
        $rules = [];
        if ($measures) {
            foreach ([
                ['Startup cash', 'startup cash|initial funding', $measures[0]['current']],
                ['Total received', 'total received|received|funds received', $received],
                ['Budget', 'budget|funding target', $budget],
                ['Remaining funds', 'remaining|remaining funds|funding gap|still needed', max(0, $budget - $received)],
            ] as [$label, $keywords, $amount]) {
                $rules[] = ["/{$claim}(?:{$keywords})(?: is| of)?[: ]+\\K{$money}/i", $label, '$'.number_format($amount)];
                $rules[] = ["/{$claim}{$money}(?=\\s+(?:{$keywords})\\b)/i", $label, '$'.number_format($amount)];
            }
            $rules[] = ['/'.$claim.'\d+(?:\.\d+)?%(?=\s+funded\b)/i', 'Budget funded', round(100 * $received / $budget, 1).'%'];
        }
        $rules[] = ['/'.$claim.'\d+ of \d+(?= tasks? (?:complete|completed|done)\b)/i', 'Tasks complete', "{$complete} of {$total}"];
        foreach (['complete' => 'complete|completed|done', 'in_progress' => 'in progress', 'not_started' => 'pending|not started', 'on_hold' => 'on hold'] as $key => $words) {
            $rules[] = ["/{$claim}\\d+(?= tasks? (?:{$words})\\b)/i", ucfirst(str_replace('_', ' ', $key)).' tasks', (string) ($counts[$key] ?? 0)];
        }
        $rules[] = ['/'.$claim.'\d+(?:\.\d+)?%(?=\s+(?:of )?tasks? complete\b)/i', 'Tasks complete', round(100 * $complete / $total, 1).'%'];
        $rules[] = ['/\b(?:project end|project ends|final deadline|project deadline)(?: on| is)?[: ]+day\s+\K\d+\b/i', 'Project end', (string) $plan->timeline->horizon_months];
        foreach ($rules as [$pattern,$label,$actual]) {
            $suggestion = preg_replace_callback($pattern, function (array $match) use (&$warnings, $label, $actual): string {
                if (str_replace(',', '', $match[0]) === str_replace(',', '', $actual)) {
                    return $match[0];
                }
                $warnings[] = "{$label} · Note {$match[0]} → Current {$actual}.";

                return $actual;
            }, $suggestion);
        }

        foreach (array_unique(array_filter([...$milestones, ...$previous])) as $name) {
            $days = array_keys($milestones, $name, true);
            $pattern = '/\b'.preg_quote($name, '/').'(?: milestone)?(?: by| on| is| due)?[: ]+day\s+\K\d+\b/i';
            if (preg_match($pattern, $note, $match)) {
                if (count($days) === 1) {
                    $day = $days[0] + 1;
                    if ((int) $match[0] !== $day) {
                        $warnings[] = "{$name} is on Day {$day}. The note says Day {$match[0]}.";
                        $suggestion = preg_replace($pattern, (string) $day, $suggestion);
                    }
                } elseif (! $days) {
                    $warnings[] = "{$name} is no longer on the timeline.";
                }

                continue;
            }
            $old = array_search($name, $previous, true);
            if ($old !== false && ! in_array($old, $days, true) && preg_match('/\bDay\s+'.($old + 1).'\b/i', $note)) {
                $warnings[] = 'Review the Day '.($old + 1)." target. {$name} ".(count($days) === 1 ? 'moved to Day '.($days[0] + 1) : 'changed on the timeline').'.';
            }
        }

        return ['warnings' => array_values(array_unique($warnings)), 'suggestion' => $suggestion === $note ? null : $suggestion];
    }
}
