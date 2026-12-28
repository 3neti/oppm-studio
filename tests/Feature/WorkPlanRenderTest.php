<?php

use App\Services\OppmYamlLoader;
use App\Services\RiskCommentary;
use App\Services\WorkPlanRenderer;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->directory = storage_path('framework/testing/'.uniqid('work-plan-'));
    File::ensureDirectoryExists($this->directory);
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

it('renders either project through the same command in the requested size', function (string $name, string $size, string $width, string $label): void {
    $path = $this->directory.'/plan.pdf';
    $this->artisan('oppm:render', [
        'input' => "resources/oppm/{$name}.yaml", '--output' => $path, '--size' => $size,
    ])->assertSuccessful();
    $pdf = File::get($path);
    expect($pdf)->toContain('/MediaBox [0.000000 0.000000 '.$width)
        ->and(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect(str_replace("\0", '', $page))->toContain($label);
    $height = $size === 'A3' ? 841.89 : 595.2;
    expect($page)->toContain(
        sprintf("1.000000 w\n\n93.000000 %.6f m", $height - 390.75),
        sprintf("1.500000 w\n\n221.625000 %.6f m\n715.500000 %.6f l", $height - 460.125, $height - 460.125),
    );
})->with([
    ['fastrac_oppm', 'A4', '841.8', 'Deliver bid by 9:00 AM'],
    ['fastrac_oppm', 'A3', '1190.55', 'Attend bid opening at 10:30 AM'],
    ['hptf_partial_progress', 'A4', '841.8', '6 of 11 initiatives complete'],
]);

it('uses the issued daily bid schedule and does not assert actual deliveries', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_oppm.yaml'));
    expect($data->timeline->dateFor(8)->toDateString())->toBe('2026-12-18')
        ->and($data->timeline->dateFor(27)->toDateString())->toBe('2027-01-06')
        ->and(array_column($data->dashboard(), 'current'))->toBe([null, null, null, null]);
});

it('renders a standalone weekly plan with arbitrary objective codes and no investment thesis', function (): void {
    $path = $this->directory.'/studio.yaml';
    File::put($path, <<<'YAML'
oppm:
  header: {project: Exhibition, wig: {text: Install all exhibits}}
  timeline: {unit: week, periods: 3, start_date: "2027-01-01"}
  key_results: [{id: ART, short_label: Artworks, target: "12"}]
  stakeholders: [{code: CUR, name: Curator}]
  initiatives:
    - {id: 1, title: Install, start: 1, end: 3, completed_periods: [1], key_results: [ART]}
  risks:
    - id: X
      title: Delayed shipment
      objective_impact: {ART: direct}
      raci: {CUR: A/R}
      review_initiative_id: 1
      review_timing: next_open
  dashboard: [{label: Installed, target: "12", current: "3"}]
  presentation:
    measures:
      art: {label: Artworks, current: Installed, target: Installed, objective: ART}
  summary:
    Status: "{art.current} of {art.target} artworks installed."
    Actions: "{actions}"
YAML);
    $this->artisan('oppm:render', ['input' => $path, '--output' => $this->directory.'/studio.pdf'])->assertSuccessful();
    $data = app(OppmYamlLoader::class)->load($path);
    expect(app(RiskCommentary::class)->describe($data))->toContain('Artworks at 25%', '14 Jan 2027 (W2)', 'CUR (R), CUR (A)');
});

it('rejects invalid plans before writing a PDF', function (string $from, string $to): void {
    $input = $this->directory.'/invalid.yaml';
    $output = $this->directory.'/invalid.pdf';
    File::put($input, str_replace($from, $to, File::get(resource_path('oppm/fastrac_oppm.yaml'))));
    $this->artisan('oppm:render', ['input' => $input, '--output' => $output])->assertFailed();
    expect(File::exists($output))->toBeFalse();
})->with([
    ['periods: 27', 'periods: 37'],
    ['end: 27', 'end: 28'],
    ['2026-12-11', '2026-13-11'],
    ['[K1, K2]', '[MISSING]'],
]);

it('draws the selected diagonals and a single continuous dashboard divider', function (float $width): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $data->presentation['diagonal_width'] = $width;
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect($page)->toContain(
        sprintf("%.6f w\n\n93.000000 204.450000 m", $width),
        "1.500000 w\n\n221.625000 135.075000 m\n715.500000 135.075000 l",
    )->not->toContain("350.250000 143.700000 m\n715.500000 143.700000 l");
})->with([1.5, 0.75, 1.0]);

it('shows the FASTrAC project leader in the rendered header', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_oppm.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect(str_replace("\0", '', $page))->toContain('Mike Mauleon');
});
