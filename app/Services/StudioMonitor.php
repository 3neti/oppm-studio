<?php

namespace App\Services;

class StudioMonitor
{
    public const APP_ID = 'app-a396d027-da6b-43d5-9760-2c819ebf6861';

    /** @return list<array{string,string,string,string}> */
    public function assess(array $checks, ?array $logs, ?array $usage, bool $production = false): array
    {
        $rows = [];
        foreach ($checks as $name => [$code, $ms, $valid]) {
            $state = match (true) {
                $production && $code === 401 => 'Critical',
                in_array($code, [401, 403, 429], true) => 'Unknown',
                ! $valid => 'Critical',
                $ms > ($name === 'PDF export' ? 2000 : 1000) => 'Warning',
                default => 'OK',
            };
            $rows[] = [$name, $state, ($code ? "HTTP $code" : 'No response')." · $ms ms", match ($state) {
                'Critical' => 'Repeat the check. Inspect Cloud health and deployment logs. Roll back a confirmed regression.',
                'Unknown' => 'Check edge restrictions, authentication or quota before declaring an outage.',
                'Warning' => 'Retest warm. Check logs for slow requests and cold starts.',
                default => 'Expected response received.',
            }];
        }
        $access = collect($logs ?? [])->where('type', 'access')->filter(fn ($row) => isset($row['data']['status'], $row['data']['path']));
        $count = $access->count();
        $errors = $access->where('data.status', '>=', 500)->count();
        $limited = $access->where('data.status', 429)->count();
        $rows[] = ['Server errors', ! $count ? 'Unknown' : ($errors * 100 > $count ? 'Critical' : ($errors ? 'Warning' : 'OK')), $count ? "$errors of $count requests" : ($logs === null ? 'Logs unavailable' : 'No recent traffic'), 'Inspect exceptions if 5xx exceeds 1%. Confirm the sample size before acting.'];
        foreach (['Workspace' => 1000, 'PDF' => 2000] as $group => $limit) {
            $times = $access->filter(function ($row) use ($group) {
                $path = explode('?', $row['data']['path'])[0];
                $pdf = in_array($path, ['/studio/pdf', '/studio/draft/pdf', '/studio/blank.pdf'], true) || (str_starts_with($path, '/examples/') && str_ends_with($path, '.pdf'));

                return ($group === 'PDF' ? $pdf : str_starts_with($path, '/studio') && ! $pdf)
                    && $row['data']['status'] < 400 && is_numeric($row['data']['duration_ms'] ?? null);
            })->pluck('data.duration_ms')->sort()->values();
            $n = $times->count();
            $p95 = $n ? $times[(int) ceil($n * 0.95) - 1] : null;
            $rows[] = ["$group p95", $p95 > $limit ? 'Warning' : ($n < 20 ? 'Unknown' : 'OK'), $n ? "$p95 ms · $n requests" : 'No samples', "Investigate above $limit ms. Below 20 samples the estimate is preliminary."];
        }
        $peak = $access->filter(fn ($r) => isset($r['loggedAt']) && str_starts_with($r['data']['path'], '/studio'))
            ->countBy(fn ($r) => substr($r['loggedAt'], 0, 19))->max() ?? 0;
        $rows[] = ['Traffic pressure', $peak >= 12 || $limited ? 'Warning' : ($count ? 'OK' : 'Unknown'), $count ? "$peak peak req/s · $limited limited" : 'No samples', 'At 12 workspace responses in one second or any 429, check bursts and shared IP quotas. Check CPU above 70% or RAM above 75% in Cloud before resizing.'];
        $app = collect($usage['applications'] ?? [])->firstWhere('identifier', self::APP_ID);
        foreach ([
            ['Studio compute', $app['totalCostCents'] ?? null, 1000],
            ['Organization', $usage['currentSpendCents'] ?? null, $usage['alert']['thresholdCents'] ?? null],
        ] as [$label, $spent, $limit]) {
            $known = is_numeric($spent) && $limit > 0 && ($usage['currency'] ?? null) === 'USD';
            $rows[] = [$label, ! $known ? 'Unknown' : ($spent >= $limit ? 'Critical' : ($spent >= $limit * 0.8 ? 'Warning' : 'OK')),
                $known ? sprintf('$%.2f of $%.2f', $spent / 100, $limit / 100) : ($limit ? sprintf('Unverified · $%.2f target', $limit / 100) : 'Unavailable'),
                $label === 'Organization' ? 'All applications combined. Review shared resources and billing alerts separately.' : 'Review the application line item at 80% of the proposed budget. Check shared charges separately.'];
        }

        return $rows;
    }

    /** @return list<array{string,string,string,string}> */
    public function resources(?string $sample): array
    {
        $cpu = $memory = null;
        if (preg_match('/^(\d+)\s+(\d+)\s+(\d+) (\d+)\s+usage_usec (\d+)\s+usage_usec (\d+)$/', trim($sample ?? ''), $m) && min($m[2], $m[3], $m[4]) > 0 && $m[6] >= $m[5]) {
            $memory = 100 * $m[1] / $m[2];
            $cpu = 100 * ($m[6] - $m[5]) * $m[4] / (2000000 * $m[3]);
        }
        $rows = [];
        foreach (['CPU' => [$cpu, 70], 'Memory' => [$memory, 75]] as $label => [$value,$limit]) {
            $rows[] = [$label, $value === null ? 'Unknown' : ($value >= $limit ? 'Warning' : 'OK'), $value === null ? 'Unavailable' : sprintf('%.1f%%', $value), ($label === 'CPU' ? 'Approximate two-second sample. ' : 'Container usage including cache. ')."Check Cloud charts for sustained usage above $limit% before scaling."];
        }

        return $rows;
    }
}
