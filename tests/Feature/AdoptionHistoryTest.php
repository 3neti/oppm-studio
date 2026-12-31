<?php

use App\Services\ActivityArchive;
use App\Services\AdoptionHistory;
use App\Services\BetaActivity;
use Illuminate\Support\Facades\Cache;

it('compares Monday weeks and calendar months across years with partial coverage', function (): void {
    $this->travelTo(now('UTC')->setDate(2027, 1, 4)->startOfDay());
    $empty = array_fill_keys(BetaActivity::ACTIONS, 0);
    $history = app(AdoptionHistory::class);
    $report = $history->compare([
        '2026-12-31' => ['visit' => 9, 'create' => 1] + $empty,
        '2027-01-01' => ['visit' => 1, 'create' => 1] + $empty,
        '2027-01-03' => ['export' => 3] + $empty,
        '2027-01-04' => $empty,
        '2027-01-05' => ['visit' => 100] + $empty,
    ]);
    expect($report['Weekly'])->toHaveCount(12)
        ->and($report['Monthly'])->toHaveCount(13)
        ->and($report['Weekly'][0]['coverage'])->toBe('1/7')
        ->and($report['Weekly'][0]['totals']['visit'])->toBe(0)
        ->and($report['Weekly'][0]['ratios']['create'])->toBe('—')
        ->and($report['Weekly'][1]['ratios'])->toBe(['create' => '20.0%', 'export' => '30.0%'])
        ->and($report['Monthly'][0]['ratios']['export'])->toBe('300.0%')
        ->and($report['Monthly'][1]['coverage'])->toBe('1/31')
        ->and($report['Monthly'][2]['totals']['visit'])->toBeNull();
    expect($history->compare($history->example())['Monthly'][0]['coverage'])->toBe('4/31');
});

it('counts leap February without rolling dates forward', function (): void {
    $this->travelTo(now('UTC')->setDate(2028, 3, 31));
    expect(app(AdoptionHistory::class)->compare([])['Monthly'][1]['coverage'])->toBe('0/29');
});

it('persists daily aggregates through cache resets and prunes the fourteenth month', function (): void {
    $a = app(ActivityArchive::class);
    $this->travelTo(now('UTC')->setDate(2027, 1, 2));
    $a->increment('visit', null);
    $a->increment('explore', 'rad');
    $a->increment('explore', 'private title');
    $a->increment('invalid', null);
    Cache::flush();
    $a->increment('visit', null);
    $counts = $a->days()['2027-01-02'];
    expect($counts)->toBe(['visit' => 2, 'explore' => 2, 'create' => 0, 'export' => 0, 'resume' => 0, 'demo:rad' => 1]);
    $this->travel(12)->months();
    $this->artisan('oppm:activity --history')->expectsOutput(json_encode(['days' => $a->days()]))->assertSuccessful();
    $this->artisan('oppm:activity --history --compact')->expectsOutput('gzip:'.base64_encode(gzencode(json_encode(['days' => $a->days()]))))->assertSuccessful();
    $this->assertDatabaseCount('beta_activity_days', 1);
    $this->travel(1)->month();
    $a->prune();
    $this->assertDatabaseCount('beta_activity_days', 0);
});
