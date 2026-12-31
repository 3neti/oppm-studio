<?php

use App\Services\AdoptionReport;
use App\Services\BetaActivity;
use App\Services\StudioExamples;

it('keeps missing days distinct from zero and weights ratios by gallery volume', function (): void {
    $service = app(AdoptionReport::class);
    $today = now('UTC');
    $row = array_fill_keys(BetaActivity::ACTIONS, 0);
    $report = $service->summarize([
        $today->toDateString() => ['visit' => 1, 'create' => 1, 'export' => 1, 'explore' => 2, 'demo:rad' => 1, 'demo:unsafe' => 42] + $row,
        $today->copy()->subDay()->toDateString() => ['visit' => 9, 'create' => 1, 'explore' => 1] + $row,
        $today->copy()->subDays(7)->toDateString() => ['visit' => 100] + $row,
    ]);
    expect($report['coverage'])->toBe(2)->and($report['ratios'])->toBe(['create' => '20.0%', 'export' => '10.0%'])
        ->and($report['known'])->toBe(1)->and(array_key_first($report['ranking']))->toBe('RAD with TDD')
        ->and($service->summarize([])['totals']['visit'])->toBeNull()
        ->and($service->summarize([$today->toDateString() => $row])['ratios']['export'])->toBe('—');
    $sample = $service->summarize($service->example());
    expect($sample['known'])->toBe($sample['totals']['explore'])->and(array_keys(AdoptionReport::DEMOS))->toBe(app(StudioExamples::class)->keys());
});

it('attributes only the first demo in a guest session and ignores arbitrary keys', function (): void {
    $this->withoutVite();
    $base = 'https://oppm-studio.3neti.com/studio/examples/';
    $this->post($base.'rad', ['mode' => 'explore'])->assertSessionHasNoErrors();
    $this->post($base.'website', ['mode' => 'explore', 'replace' => true])->assertSessionHasNoErrors();
    $counts = app(BetaActivity::class)->week()[now('UTC')->toDateString()];
    expect($counts['explore'])->toBe(1)->and($counts['demo:rad'])->toBe(1)->and($counts)->not->toHaveKey('demo:website');
    $this->flushSession();
    app(BetaActivity::class)->count(session()->driver(), 'explore', 'private value');
    expect(json_encode(app(BetaActivity::class)->week()))->not->toContain('private value');
});
