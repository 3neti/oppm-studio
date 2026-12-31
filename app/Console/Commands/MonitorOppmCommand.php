<?php

namespace App\Console\Commands;

use App\Services\StudioMonitor;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class MonitorOppmCommand extends Command
{
    protected $signature = 'oppm:monitor {--password-file= : Protected staging password file instead of hidden prompt}';

    protected $description = 'Check private staging once and save an operator-only HTML snapshot with a simulated incident';

    public function handle(StudioMonitor $monitor): int
    {
        $file = $this->option('password-file');
        $password = $file ? trim(File::get($file)) : ($this->input->isInteractive() ? $this->secret('Private staging password') : null);
        if (! $password) {
            $this->error('Staging credentials required.');

            return self::INVALID;
        }

        $checks = [];
        foreach (['Health' => ['/up', 'Application up'], 'Gallery' => ['/', 'Website Redesign'], 'PDF export' => ['/studio/blank.pdf', '%PDF-']] as $label => [$path, $marker]) {
            $started = hrtime(true);
            try {
                $result = Http::withBasicAuth('admin', $password)->withoutRedirecting()->connectTimeout(5)->timeout(12)
                    ->get('https://oppm-studio-staging-htz7oo.laravel.cloud'.$path);
                $valid = $result->ok() && str_contains($result->body(), $marker);
                $code = $result->status();
            } catch (ConnectionException) {
                $valid = false;
                $code = 0;
            }
            $checks[$label] = [$code, round((hrtime(true) - $started) / 1e6), $valid];
        }

        $logs = $this->cloud(['environment:logs', 'oppm-studio', 'staging', '--minutes=15']);
        $usage = $this->cloud(['usage']);
        $rows = $monitor->assess($checks, $logs, $usage);
        $simulation = $monitor->assess(['Health' => [503, 500, false], 'Gallery' => [200, 1420, true], 'PDF export' => [200, 2800, true]],
            array_map(fn ($i) => ['type' => 'access', 'loggedAt' => '2026-01-01T09:00:00Z', 'data' => [
                'path' => $i % 2 ? '/studio' : '/studio/pdf', 'status' => match ($i) {
                    0 => 500, 1 => 429, default => 200
                }, 'duration_ms' => $i % 2 ? 1420 : 2800,
            ]], range(0, 49)),
            ['currency' => 'USD', 'currentSpendCents' => 3400, 'alert' => ['thresholdCents' => 4000], 'applications' => [['identifier' => StudioMonitor::APP_ID, 'totalCostCents' => 1100]]]);
        $this->table(['Signal', 'State', 'Reading'], array_map(fn ($row) => array_slice($row, 0, 3), $rows));
        $path = storage_path('app/private/oppm-monitor.html');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, view('monitor', [
            'rows' => $rows, 'simulation' => $simulation, 'checked' => now('UTC')->format('Y-m-d H:i:s').' UTC',
            'billing' => $usage['lastUpdatedAt'] ?? 'Unavailable', 'logCount' => count($logs ?? []),
        ])->render());
        $this->info($path);

        return self::SUCCESS;
    }

    private function cloud(array $arguments): ?array
    {
        try {
            $result = Process::timeout(20)->run(['cloud', ...$arguments, '--json', '-n']);
            $data = json_decode($result->output(), true);

            return $result->successful() && is_array($data) ? $data : null;
        } catch (\RuntimeException) {
            return null;
        }
    }
}
