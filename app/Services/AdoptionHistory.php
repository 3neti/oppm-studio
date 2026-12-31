<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class AdoptionHistory
{
    /** @param array<string,array<string,int>|null> $days */
    public function compare(array $days): array
    {
        $today = CarbonImmutable::today('UTC');
        $periods = [];
        foreach (['Weekly' => 12, 'Monthly' => 13] as $label => $length) {
            $weekly = $label === 'Weekly';
            $anchor = $weekly ? $today->startOfWeek(1) : $today->startOfMonth();
            foreach (range(0, $length - 1) as $offset) {
                $start = $weekly ? $anchor->subWeeks($offset) : $anchor->subMonths($offset);
                $end = $weekly ? $start->addDays(6) : $start->endOfMonth()->startOfDay();
                $samples = [];
                for ($date = $start; $date <= $end && $date <= $today; $date = $date->addDay()) {
                    $row = $days[$date->toDateString()] ?? null;
                    if (is_array($row)) {
                        $samples[] = $row;
                    }
                }
                $totals = [];
                foreach (BetaActivity::ACTIONS as $action) {
                    $totals[$action] = $samples ? array_sum(array_column($samples, $action)) : null;
                }
                $ratios = [];
                foreach (['create', 'export'] as $action) {
                    $ratios[$action] = $totals['visit'] ? number_format(100 * $totals[$action] / $totals['visit'], 1).'%' : '—';
                }
                $periods[$label][] = [
                    'label' => $weekly ? $start->format('M j, Y') : $start->format('M Y'),
                    'coverage' => count($samples).'/'.($weekly ? 7 : $start->daysInMonth),
                    'totals' => $totals, 'ratios' => $ratios,
                ];
            }
        }

        return $periods;
    }

    /** @return array<string,array<string,int>> */
    public function example(): array
    {
        $days = [];
        $today = CarbonImmutable::today('UTC');
        $start = $today->startOfMonth()->subMonths(12);
        foreach ($start->daysUntil($today) as $i => $date) {
            $visits = 12 + (int) ($i / 7) + ($i * 13) % 17;
            $days[$date->toDateString()] = array_combine(BetaActivity::ACTIONS, [
                $visits, (int) ($visits * .52), (int) ($visits * (.15 + ($i % 29) / 170)), (int) ($visits * .18), (int) ($visits * .11),
            ]);
        }

        return $days;
    }
}
