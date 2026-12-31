<?php

namespace App\Services;

class AdoptionReport
{
    public const DEMOS = [
        'orders' => 'The First 100 Orders',
        'website' => 'Website Redesign', 'event' => 'Community Conference', 'product' => 'Product Launch', 'wedding' => 'Wedding Planning',
        'library' => 'Community Library Launch', 'rad' => 'RAD with TDD', 'cicd' => 'Web App CI/CD', 'pagibig' => 'Pag-IBIG Home Purchase',
    ];

    /** @return array<string,array<string,int>> */
    public function example(): array
    {
        $days = [];
        $today = now('UTC')->startOfDay();
        foreach ([[31, 15, 6, 3, 1], [45, 22, 9, 7, 3], [38, 18, 7, 5, 4], [54, 27, 15, 11, 6], [66, 32, 18, 15, 9], [79, 40, 21, 14, 11], [62, 29, 18, 12, 7]] as $index => $row) {
            $counts = array_combine(BetaActivity::ACTIONS, $row);
            $weights = ['website', 'rad', 'website', 'pagibig', 'cicd', 'library', 'rad', 'event', 'product', 'wedding', 'pagibig', 'website'];
            for ($i = 0; $i < $row[1]; $i++) {
                $key = 'demo:'.$weights[$i % count($weights)];
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            $days[$today->copy()->subDays(6 - $index)->toDateString()] = $counts;
        }

        return $days;
    }

    /**
     * @param  array<string,array<string,int>|null>  $activity
     * @return array{days:array,totals:array,ratios:array,ranking:array,known:int,coverage:int,peak:int}
     */
    public function summarize(array $activity): array
    {
        $days = [];
        $today = now('UTC')->startOfDay();
        foreach (range(6, 0) as $offset) {
            $date = $today->copy()->subDays($offset)->toDateString();
            $row = $activity[$date] ?? null;
            $days[$date] = is_array($row) && count(array_intersect_key($row, array_flip(BetaActivity::ACTIONS))) === count(BetaActivity::ACTIONS) ? $row : null;
        }
        $samples = array_filter($days);
        $coverage = count($samples);
        $totals = [];
        foreach (BetaActivity::ACTIONS as $action) {
            $totals[$action] = $coverage ? array_sum(array_column($samples, $action)) : null;
        }
        $ratios = [];
        foreach (['create', 'export'] as $action) {
            $ratios[$action] = $totals['visit'] ? number_format(100 * $totals[$action] / $totals['visit'], 1).'%' : '—';
        }
        $ranking = [];
        foreach (self::DEMOS as $key => $title) {
            $ranking[$title] = array_sum(array_column($samples, 'demo:'.$key));
        }
        arsort($ranking);
        $known = array_sum($ranking);
        $peak = 1;
        foreach ($samples as $sample) {
            $peak = max($peak, max(array_intersect_key($sample, $totals)));
        }

        return compact('days', 'totals', 'ratios', 'ranking', 'known', 'coverage', 'peak');
    }
}
