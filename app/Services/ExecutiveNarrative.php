<?php

namespace App\Services;

use App\Data\OppmData;

final class ExecutiveNarrative
{
    public function __construct(public readonly string $heading, public readonly string $text) {}

    /** @param list<array<string,mixed>> $metrics
     * @param  array<string,mixed>|null  $previous
     */
    public static function generate(OppmData $end, array $metrics, ?array $previous, ?OppmData $start): self
    {
        $parts = [];
        $progress = app(PlanComparison::class);
        $total = $progress->progress($end);
        $heading = $previous ? 'Since '.$previous['date'].($start ? '' : ' · Scoreboard comparison only') : 'First recorded review';
        if ($start) {
            $initial = $progress->progress($start);
            $gain = $total['complete'] - $initial['complete'];
            if ($gain > 0 && $initial['tasks'] === $total['tasks']) {
                $parts[] = 'We completed '.$gain.' more '.($gain === 1 ? 'task' : 'tasks').', bringing the total to '.$total['complete'].' of '.$total['tasks'].'.';
            } elseif ($gain !== 0 || $initial['tasks'] !== $total['tasks']) {
                $parts[] = "Completed tasks changed from {$initial['complete']} of {$initial['tasks']} to {$total['complete']} of {$total['tasks']}.";
            }
        } elseif (! $previous) {
            $parts[] = "We completed {$total['complete']} of {$total['tasks']} tasks. This is the baseline for future reviews.";
        }
        $prior = collect($previous['scoreboard'] ?? [])->keyBy('label');
        foreach ($metrics as $metric) {
            $label = $metric['label'];
            $old = $prior->get($label);
            $currency = $metric['currency'] ? ($metric['currency_code'] ?? 'USD') : '';
            if (! $old || ($old['currency'] ? ($old['currency_code'] ?? 'USD') : '') !== $currency) {
                continue;
            }
            $prefix = $currency === 'USD' ? '$' : ($currency ? $currency.' ' : '');
            $amount = fn (int $value): string => $prefix.number_format($value);
            $delta = $metric['current'] - $old['current'];
            $to = $amount($metric['current']);
            $target = $amount($metric['target']);
            $from = $amount($old['current']);
            if ($delta > 0 && $currency && strcasecmp($label, 'Total received') === 0) {
                $parts[] = 'We received another '.$amount($delta).", bringing funding to $to of $target.";
            } elseif ($delta && ! $currency && preg_match('/^Qualified (.+)$/i', $label, $match)) {
                $parts[] = "$to of $target {$match[1]} now qualify, ".($delta > 0 ? 'up' : 'down')." from $from.";
            } elseif ($delta) {
                $parts[] = $label.($delta > 0 ? ' rose' : ' fell')." from $from to $to.";
            }
            if ($metric['target'] !== $old['target']) {
                $parts[] = $label.' target changed from '.$amount($old['target'])." to $target.";
            }
        }
        if (! $parts) {
            $parts[] = $start && $start->toArray() === $end->toArray() ? 'The OPPM was unchanged.' : 'No movement was recorded in comparable scoreboard measures.';
        }
        if ($start) {
            $oldRisks = collect($start->risks->all())->keyBy('id');
            foreach ($end->risks as $risk) {
                $old = $oldRisks->get($risk->id);
                if ($risk->status === 'resolved' && $old?->title === $risk->title && $old->status !== 'resolved') {
                    $parts[] = 'We closed the risk concerning '.preg_replace_callback('/^[A-Z](?=[a-z])/', fn (array $m): string => strtolower($m[0]), rtrim($risk->title, '.')).'.';
                }
            }
        }
        foreach ($end->risks as $risk) {
            if ($risk->status === 'immediate') {
                $title = rtrim($risk->title, '.');
                $parts[] = preg_match('/ unresolved$/i', $title) ? preg_replace('/ unresolved$/i', ' remains unresolved.', $title) : 'Immediate priority: '.$title.'.';
                break;
            }
        }

        return new self($heading, implode(' ', $parts));
    }
}
