<?php

namespace App\Services;

use App\Data\OppmData;

class RiskNoteReview
{
    /** @return array{status:string,day:?int,action:string,responsible:string,accountable:string} */
    public function context(array $risk, OppmData $plan): array
    {
        $names = array_column($plan->stakeholders(), 'name', 'code');
        $owners = [];
        foreach (['R' => 'responsible', 'A' => 'accountable'] as $letter => $key) {
            $assigned = array_filter($risk['raci'], fn (string $value): bool => in_array($letter, explode('/', $value), true));
            ksort($assigned);
            $owners[$key] = $assigned ? implode(', ', array_map(fn (string $code): string => $names[$code] ?? $code, array_keys($assigned))) : 'Unassigned';
        }

        return $owners + [
            'status' => $risk['status'],
            'day' => $risk['review_day'] ?? null,
            'action' => $risk['target_or_threshold'],
        ];
    }

    /** @return list<string> */
    public function warnings(string $note, array $original, array $live, array $roles): array
    {
        $warnings = [];
        $statuses = ['resolved' => 'resolved', 'pending' => 'pending', 'immediate' => 'urgent'];
        $status = $original['status'];
        if (preg_match('/^(resolved|closed|pending|urgent|immediate)\b/i', $note, $match)) {
            $status = match (strtolower($match[1])) {
                'closed', 'resolved' => 'resolved',
                'pending' => 'pending',
                default => 'immediate',
            };
        }
        $hasDeadline = preg_match('/\b(?:by|due(?: on)?)\s+day\s+(\d+)\b/i', $note, $match);
        if ($status !== $live['status']) {
            $warnings[] = 'Status changed from '.$statuses[$status].' to '.$statuses[$live['status']].'.';
        } elseif ($live['status'] === 'resolved' && $hasDeadline) {
            $warnings[] = 'This risk is resolved. Review the deadline still in the note.';
        }
        $day = $hasDeadline ? (int) $match[1] : $original['day'];
        if ($live['status'] !== 'resolved' && $day !== $live['day']) {
            $was = $day === null ? 'unassigned' : 'Day '.$day;
            $now = $live['day'] === null ? 'unassigned' : 'Day '.$live['day'];
            $warnings[] = "Deadline changed from {$was} to {$now}.";
        }
        if ($live['status'] !== 'resolved' && $original['responsible'] === $live['responsible']) {
            foreach ($roles as $role) {
                $aliases = [$role['name'], $role['code']];
                if (preg_match('/^([A-Z]{2,})\b/', $role['name'], $prefix)) {
                    $aliases[] = $prefix[1];
                }
                foreach ($aliases as $alias) {
                    $actor = preg_quote($alias, '/');
                    if (preg_match('/^(?:By Day \d+,?\s+)?'.$actor.'\s+(?:will|must|drafts?|reviews?|checks?|confirms?|submits?)\b/i', $note)
                        && ! in_array($role['name'], explode(', ', $live['responsible']), true)) {
                        $warnings[] = "The note names {$alias}. The responsible role is ".$live['responsible'].'.';
                        break 2;
                    }
                }
            }
        }
        foreach (['responsible', 'accountable'] as $key) {
            if ($original[$key] !== $live[$key]) {
                $warnings[] = ucfirst($key).' role changed from '.$original[$key].' to '.$live[$key].'.';
            }
        }
        if ($original['action'] !== $live['action']) {
            $warnings[] = 'The risk action changed. Check the wording against the live action.';
        }

        return $warnings;
    }
}
