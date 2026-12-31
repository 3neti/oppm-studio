<?php

namespace App\Console\Commands;

use App\Services\AdoptionHistory;
use App\Services\AdoptionReport;
use App\Services\StudioMonitor;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class MonitorOppmCommand extends Command
{
    protected $signature = 'oppm:monitor {--production : Check public beta} {--feedback-open= : Number of unresolved reports after inbox review} {--password-file= : Protected staging password file instead of hidden prompt}';

    protected $description = 'Check staging or public production once and save an operator-only HTML snapshot with a simulated incident';

    public function handle(StudioMonitor $monitor): int
    {
        $production = $this->option('production');
        $feedback = $this->option('feedback-open');
        if (($production && $this->option('password-file') !== null) || ($feedback !== null && (! $production || ! ctype_digit($feedback)))) {
            $this->error('Use a password file only on staging and a nonnegative feedback count only on production.');

            return self::INVALID;
        }
        $base = $production ? 'https://oppm-studio.3neti.com' : 'https://oppm-studio-staging-htz7oo.laravel.cloud';
        $client = Http::withHeaders(['X-Studio-Probe' => '1'])->withoutRedirecting()->connectTimeout(5)->timeout(12);
        if (! $production) {
            $file = $this->option('password-file');
            $password = $file ? trim(File::get($file)) : ($this->input->isInteractive() ? $this->secret('Private staging password') : null);
            if (! $password) {
                $this->error('Staging credentials required.');

                return self::INVALID;
            }
            $client->withBasicAuth('admin', $password);
        }

        $checks = [];
        foreach (['Health' => ['/up', 'Application up'], 'Gallery' => ['/', 'Website Redesign'], 'PDF export' => ['/studio/blank.pdf', '%PDF-']] as $label => [$path, $marker]) {
            $started = hrtime(true);
            try {
                $result = $client->get($base.$path);
                $valid = $result->ok() && str_contains($result->body(), $marker);
                $code = $result->status();
            } catch (ConnectionException) {
                $valid = false;
                $code = 0;
            }
            $checks[$label] = [$code, round((hrtime(true) - $started) / 1e6), $valid];
        }

        $logs = $this->cloud(['environment:logs', 'oppm-studio', $production ? 'beta-production' : 'staging', '--minutes=15']);
        $usage = $this->cloud(['usage']);
        $rows = $monitor->assess($checks, $logs, $usage, $production);
        $directory = storage_path('app/private');
        File::ensureDirectoryExists($directory);
        $history = [];
        $activity = [];
        if ($production) {
            [$resources,$snapshot] = $this->sampleProduction();
            $archive = $snapshot['days'] ?? $snapshot;
            $activity = array_filter($archive, fn ($day) => $day >= now('UTC')->subDays(6)->toDateString(), ARRAY_FILTER_USE_KEY);
            if ($snapshot === []) {
                $this->error('Activity unavailable. The existing reports have been preserved.');

                return self::FAILURE;
            }
            $rows = array_merge($rows, $monitor->resources($resources));
            $rows[] = ['Open feedback', $feedback === null ? 'Unknown' : ((int) $feedback ? 'Review' : 'OK'), $feedback ?? 'Not reviewed', 'Search lester@3neti.com for “OPPM Studio feedback”. Prioritize privacy, lost work and blocked exports. Record counts only.'];
            $file = $directory.'/beta-observations.json';
            $history = collect(File::exists($file) ? File::json($file) : [])
                ->where('time', '>=', now()->subDays(7)->timestamp)
                ->prepend(['time' => now()->timestamp, 'values' => array_column($rows, 2, 0), 'states' => array_column($rows, 1, 0)])
                ->values()->all();
            File::replace($file, json_encode($history, JSON_THROW_ON_ERROR), 0600);
        }
        $simulation = $monitor->assess(['Health' => [503, 500, false], 'Gallery' => [200, 1420, true], 'PDF export' => [200, 2800, true]],
            array_map(fn ($i) => ['type' => 'access', 'loggedAt' => '2026-01-01T09:00:00Z', 'data' => [
                'path' => $i % 2 ? '/studio' : '/studio/pdf', 'status' => match ($i) {
                    0 => 500, 1 => 429, default => 200
                }, 'duration_ms' => $i % 2 ? 1420 : 2800,
            ]], range(0, 49)),
            ['currency' => 'USD', 'currentSpendCents' => 3400, 'alert' => ['thresholdCents' => 4000], 'applications' => [['identifier' => StudioMonitor::APP_ID, 'totalCostCents' => 1100]]]);
        $this->table(['Signal', 'State', 'Reading'], array_map(fn ($row) => array_slice($row, 0, 3), $rows));
        $path = $directory.($production ? '/beta-monitor.html' : '/oppm-monitor.html');
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, view('monitor', [
            'activity' => $activity, 'production' => $production, 'history' => $history, 'rows' => $rows, 'simulation' => $simulation, 'checked' => now('UTC')->format('Y-m-d H:i:s').' UTC',
            'billing' => $usage['lastUpdatedAt'] ?? 'Unavailable', 'logCount' => count($logs ?? []),
        ])->render(), 0600);
        $this->info($path);
        if ($production) {
            $report = app(AdoptionReport::class);
            $adoption = $directory.'/beta-adoption.html';
            File::replace($adoption, view('adoption', [
                'reports' => ['live' => $report->summarize($activity), 'example' => $report->summarize($report->example())],
                'checked' => now('UTC')->format('Y-m-d H:i').' UTC',
            ])->render(), 0600);
            $this->info($adoption);
            $trends = app(AdoptionHistory::class);
            $path = $directory.'/beta-history.html';
            File::replace($path, view('history', [
                'reports' => ['live' => $trends->compare($archive), 'example' => $trends->compare($trends->example())],
                'checked' => now('UTC')->format('Y-m-d H:i').' UTC',
            ])->render(), 0600);
            $this->info($path);
        }

        return self::SUCCESS;
    }

    /** @return array{?string,array} */
    private function sampleProduction(): array
    {
        $command = $this->cloud(['command:run', 'env-a3970e6a-9f29-4714-87a7-516ed2352ba0', '--cmd=cat /sys/fs/cgroup/memory.current /sys/fs/cgroup/memory.max /sys/fs/cgroup/cpu.max; grep "^usage_usec" /sys/fs/cgroup/cpu.stat; sleep 2; grep "^usage_usec" /sys/fs/cgroup/cpu.stat; echo ACTIVITY; if test -f app/Services/BetaActivity.php; then if test -f app/Services/ActivityArchive.php; then php artisan oppm:activity --history --compact; else php artisan oppm:activity; fi; fi'], true);

        [$resources,$json] = array_pad(explode('ACTIVITY', $command['output'] ?? '', 2), 2, '');
        $payload = trim($json);
        if (str_starts_with($payload, 'gzip:')) {
            $compressed = base64_decode(substr($payload, 5), true);
            $payload = $compressed ? (@gzdecode($compressed, 262144) ?: '') : '';
        }
        $activity = json_decode($payload, true);

        return [trim($resources), is_array($activity) ? $activity : []];
    }

    private function cloud(array $arguments, bool $stream = false): ?array
    {
        try {
            $result = Process::timeout(20)->run(['cloud', ...$arguments, ...($stream ? [] : ['--json']), '-n']);
            $data = json_decode($stream ? collect(explode("\n", trim($result->output())))->last() : $result->output(), true);

            return $result->successful() && is_array($data) ? $data : null;
        } catch (\RuntimeException) {
            return null;
        }
    }
}
