<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecoveryPlans
{
    /**
     * Each project writes only its own events. Follow the previous event ID
     * so undoing a request cannot attach a response to another request.
     *
     * @param  array<string|int,mixed>  $parent
     * @param  array<string|int,mixed>  $child
     * @return list<array<string,mixed>>
     */
    public function threads(array $parent, array $child, string $childKey): array
    {
        $closed = [];
        foreach ($parent['weeklyReviews'] ?? [] as $review) {
            foreach ($review['escalationResults'] ?? [] as $id => $result) {
                if ($result === 'Done') {
                    $closed[$id] = $review['date'];
                }
            }
        }
        $threads = [];
        foreach ($parent['escalations'] ?? [] as $item) {
            if ($item['child'] !== $childKey || empty($item['action'])) {
                continue;
            }
            $id = $item['id'];
            $cursor = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
            // Freeze what the parent reviewed even if the child later undoes an edit.
            $history = array_column($parent['recoveryReviews'][$id] ?? [], null, 'id');
            $last = last($history);
            $cursor = $last['id'] ?? $cursor;
            $status = $last['status'] ?? 'Requested';
            while ($status !== 'Closed') {
                $source = match ($status) {
                    'Requested','Reopened','Evidence returned' => $child,
                    'Accepted' => isset($parent['recoveryEvents'][$cursor]) ? $parent : $child,
                    default => $parent,
                };
                $event = $source['recoveryEvents'][$cursor] ?? null;
                if (! $event || isset($history[$event['id']])) {
                    break;
                }
                $cursor = $event['id'];
                $history[$cursor] = $event;
                $status = $event['status'];
            }
            if ($status === 'Closed') {
                $closed[$id] = substr(last($history)['at'], 0, 10);
            }
            $threads[] = $item + ['history' => array_values($history), 'version' => hash('sha256', $cursor), 'cursor' => $cursor, 'status' => $status, 'closedOn' => $closed[$id] ?? null];
        }

        return $threads;
    }

    /** @param array<string,mixed> $thread
     * @param  array<string,string>  $input
     * @return array<string,string>
     */
    public function event(array $thread, array $input, bool $isParent, string $actor): array
    {
        $step = $input['step'];
        $allowed = match ($thread['status']) {
            'Submitted' => $isParent ? ['accept', 'reopen'] : [],
            'Accepted' => $isParent ? ['reopen'] : ['evidence'],
            'Evidence submitted' => $isParent ? ['close', 'reopen'] : [],
            'Evidence returned' => $isParent ? [] : ['evidence'],
            'Closed' => $isParent ? ['reopen'] : [],
            default => $isParent ? [] : ['submit'],
        };
        if (($thread['closedOn'] && $thread['status'] !== 'Closed') || $input['version'] !== $thread['version'] || ! in_array($step, $allowed, true)) {
            throw ValidationException::withMessages(['step' => 'This request changed or is unavailable. Reload the project.']);
        }
        if ($step === 'submit' && $input['finish'] < $thread['date']) {
            throw ValidationException::withMessages(['finish' => 'Choose a finish date on or after the request.']);
        }
        if ($step === 'evidence' && $input['completed'] < $thread['date']) {
            throw ValidationException::withMessages(['completed' => 'Completion cannot precede the corrective request.']);
        }
        $status = match ($step) {
            'submit' => 'Submitted',
            'accept' => 'Accepted',
            'evidence' => 'Evidence submitted',
            'close' => 'Closed',
            'reopen' => in_array($thread['status'], ['Evidence submitted', 'Closed'], true) ? 'Evidence returned' : 'Reopened',
        };

        return ['id' => (string) Str::uuid(), 'status' => $status, 'actor' => $actor, 'at' => now()->toIso8601String()] + array_intersect_key($input, array_flip(['plan', 'finish', 'feedback', 'completed', 'evidence', 'reference', 'review']));
    }
}
