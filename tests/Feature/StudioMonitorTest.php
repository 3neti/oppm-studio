<?php

use App\Services\StudioMonitor;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

it('separates project costs from organization spending even when billing is incomplete', function (?int $amount, string $level): void {
    $rows = app(StudioMonitor::class)->assess([], null, [
        'currency' => 'USD', 'currentSpendCents' => 14089, 'alert' => ['thresholdCents' => 4000],
        'applications' => [['identifier' => 'other', 'totalCostCents' => 9500], ['identifier' => StudioMonitor::APP_ID, 'totalCostCents' => $amount]],
    ]);
    $levels = array_column($rows, 1, 0);
    expect($levels['Organization'])->toBe('Critical')->and($levels['Studio compute'])->toBe($level)
        ->and($levels['Server errors'])->toBe('Unknown');
})->with([[null, 'Unknown'], [0, 'OK'], [799, 'OK'], [800, 'Warning'], [1000, 'Critical']]);

it('distinguishes outages, authentication problems and slow responses', function (): void {
    $checks = ['Health' => [503, 10, false], 'Gallery' => [401, 90, false], 'PDF export' => [200, 2100, true], 'Timeout' => [0, 12000, false], 'Quota' => [429, 20, false]];
    $levels = array_column(app(StudioMonitor::class)->assess($checks, [], null), 1, 0);
    expect($levels)->toMatchArray(['Health' => 'Critical', 'Gallery' => 'Unknown', 'PDF export' => 'Warning', 'Timeout' => 'Critical', 'Quota' => 'Unknown']);
});

it('classifies sampled latency separately from server errors and bursts', function (): void {
    $access = fn ($status, $path, $ms) => ['type' => 'access', 'loggedAt' => '2026-12-31T02:00:00Z', 'data' => ['status' => $status, 'path' => $path, 'duration_ms' => $ms]];
    $logs = array_fill(0, 19, $access(200, '/studio', 85));
    $logs[] = $access(200, '/studio', 1300);
    $logs[] = $access(200, '/studio/pdf?size=A3', 2500);
    $logs[] = $access(500, '/studio', 5000);
    $rows = app(StudioMonitor::class)->assess([], $logs, null);
    expect(array_column($rows, 1, 0))->toMatchArray(['Server errors' => 'Critical', 'Workspace p95' => 'OK', 'PDF p95' => 'Warning', 'Traffic pressure' => 'Warning'])
        ->and(array_column($rows, 2, 0)['Workspace p95'])->toBe('85 ms · 20 requests');
});

it('creates a private report with simulated data and no credentials or visitor records', function (): void {
    Http::preventStrayRequests();
    Http::fake(['*/up' => Http::response('Application up'), '*/studio/blank.pdf' => Http::response('%PDF-'), '*' => Http::response('Website Redesign')]);
    Process::fake(['*' => Process::result(output: '[{"type":"access","data":{"path":"/studio","status":200,"ip":"visitor-private"}}]')]);
    $original = storage_path();
    $temp = sys_get_temp_dir().'/studio-monitor-'.bin2hex(random_bytes(8));
    try {
        app()->useStoragePath($temp);
        $this->artisan('oppm:monitor')->expectsQuestion('Private staging password', 'fake-private')->assertSuccessful();
        $report = File::get(storage_path('app/private/oppm-monitor.html'));
        expect($report)->toContain('Simulation only', 'HTTP 503', 'HTTP 200', '1 log entries')
            ->not->toContain('visitor-private', 'fake-private', base64_encode('admin:fake-private'));
        Http::assertSentCount(3);
    } finally {
        app()->useStoragePath($original);
        File::deleteDirectory($temp);
    }
});
