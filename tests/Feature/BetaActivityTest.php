<?php

use App\Services\BetaActivity;

beforeEach(function (): void {
    $this->withoutVite();
    $this->origin = 'https://oppm-studio.3neti.com';
    $this->activity = app(BetaActivity::class);
    $this->today = now('UTC')->toDateString();
});

it('counts successful actions once per session without keeping plan fields', function (): void {
    $this->get($this->origin.'/')->assertOk();
    $this->get($this->origin.'/')->assertOk();
    $this->post($this->origin.'/studio/examples/website', ['mode' => 'explore'])->assertRedirect();
    $this->get($this->origin.'/studio')->assertOk();
    $this->get($this->origin.'/studio/pdf?download=0')->assertOk();
    expect($this->activity->week()[$this->today])->toBe(['visit' => 1, 'explore' => 1, 'create' => 0, 'export' => 0, 'resume' => 0, 'demo:website' => 1]);
    $this->get($this->origin.'/studio', ['X-Studio-Continue' => '1'])->assertOk();
    $this->get($this->origin.'/studio/pdf?download=1')->assertOk();
    $this->get($this->origin.'/examples/library.pdf')->assertOk();
    $this->post($this->origin.'/studio/examples/library', ['mode' => 'mine', 'project' => 'Private title', 'leader' => 'Sam', 'objective' => 'Build', 'replace' => true])->assertSessionHasNoErrors();
    expect($this->activity->week()[$this->today])->toBe(array_fill_keys(BetaActivity::ACTIONS, 1) + ['demo:website' => 1]);
    $this->delete($this->origin.'/studio/guest-data')->assertNoContent();
    $this->get($this->origin.'/')->assertOk();
    expect($this->activity->week()[$this->today]['visit'])->toBe(2);
    $this->artisan('oppm:activity')->expectsOutput(json_encode($this->activity->week()))->assertSuccessful();
    $this->travel(7)->days();
    expect(array_filter($this->activity->week()))->toBeEmpty();
});

it('ignores probes, opt outs, prefetch, other hosts and rejected actions', function (): void {
    foreach (['DNT' => '1', 'Sec-GPC' => '1', 'X-Studio-Probe' => '1', 'Purpose' => 'prefetch'] as $key => $value) {
        $this->get($this->origin.'/', [$key => $value])->assertOk();
    }
    $this->get('https://staging.test/')->assertOk();
    $this->post($this->origin.'/studio/examples/library', ['mode' => 'mine'])->assertSessionHasErrors();
    $this->post($this->origin.'/studio/draft/restore', [])->assertSessionHasErrors();
    expect(array_filter($this->activity->week()))->toBeEmpty();
});

it('counts a successful restore after a rejected snapshot and separates UTC days', function (): void {
    $this->post($this->origin.'/studio/examples/library')->assertRedirect();
    $snapshot = $this->get($this->origin.'/studio')->inertiaProps('snapshot');
    $this->flushSession();
    $this->post($this->origin.'/studio/draft/restore', [])->assertSessionHasErrors();
    $this->post($this->origin.'/studio/draft/restore', compact('snapshot'))->assertSessionHasNoErrors();
    expect($this->activity->week()[$this->today]['resume'])->toBe(1);
    $this->travel(1)->day();
    $this->get($this->origin.'/studio', ['X-Studio-Continue' => '1'])->assertOk();
    expect(array_column(array_filter($this->activity->week()), 'resume'))->toBe([1, 1]);
});

it('counts each film event once per UTC session day and respects privacy preferences', function (string $event): void {
    $url = $this->origin.'/films/activity/'.$event;
    foreach (['DNT', 'Sec-GPC', 'X-Studio-Probe'] as $header) {
        $this->postJson($url, [], [$header => '1'])->assertNoContent();
    }
    expect($this->activity->week()[$this->today][$event] ?? 0)->toBe(0);
    $this->postJson($url)->assertNoContent();
    $this->postJson($url)->assertNoContent();
    expect($this->activity->week()[$this->today][$event])->toBe(1);
    $this->postJson($this->origin.'/films/activity/visit')->assertNotFound();
    $this->travel(1)->day();
    $this->postJson($url)->assertNoContent();
    expect($this->activity->week()[now('UTC')->toDateString()][$event])->toBe(1);
})->with(BetaActivity::VIDEO_ACTIONS);

it('serves public PDFs and separates anonymous download totals from plan exports', function (string $slug, string $file, string $counter): void {
    $url = $this->origin.'/publications/'.$slug.'.pdf';
    $reader = $this->get($url.'?inline=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($reader->headers->get('Content-Disposition'))->toStartWith('inline;')->toContain($file)
        ->and($reader->getFile()->getRealPath())->toBe(resource_path('publications/'.$file));
    $this->get($url.'?inline=1', ['Range' => 'bytes=0-4'])->assertStatus(206);
    foreach (['DNT', 'Sec-GPC', 'X-Studio-Probe'] as $header) {
        $this->get($url, [$header => '1'])->assertOk();
    }
    $this->head($url)->assertOk();
    $this->get($url, ['Purpose' => 'prefetch'])->assertOk();
    $this->get($this->origin.'/publications/unknown.pdf')->assertNotFound();
    expect($this->activity->week()[$this->today])->toBeNull();
    $pdf = $this->get($url)->assertOk()->assertDownload($file)->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getFile()->getRealPath())->toBe(resource_path('publications/'.$file));
    $this->get($url)->assertOk();
    expect($this->activity->week()[$this->today])->toBe(array_fill_keys(BetaActivity::ACTIONS, 0) + [$counter => 1]);
    $this->travel(1)->day();
    $this->get($url)->assertOk();
    expect($this->activity->week()[now('UTC')->toDateString()][$counter])->toBe(1);
})->with([
    ['white-paper', 'The-One-Page-Execution-System.pdf', 'white_paper'],
    ['execution-map', 'The-One-Page-Execution-Map.pdf', 'execution_map'],
    ['worksheet', 'Review-Agenda-and-Worksheet.pdf', 'worksheet'],
]);
