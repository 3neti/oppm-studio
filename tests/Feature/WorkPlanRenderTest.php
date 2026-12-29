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
    ['fastrac_task_7_partial_progress', 'A4', '841.8', 'Day 3 simulation'],
    ['fastrac_task_7_partial_progress', 'A3', '1190.55', '3 of 22 tasks complete'],
    ['fastrac_task_7', 'A4', '841.8', 'Lester Hurtado'],
    ['fastrac_task_7', 'A3', '1190.55', 'Day 21'],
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

it('limits simulated FASTrAC progress to the five available tasks and keeps the original dates', function (): void {
    $loader = app(OppmYamlLoader::class);
    $plan = $loader->load(resource_path('oppm/fastrac_oppm.yaml'));
    $sample = $loader->load(resource_path('oppm/fastrac_partial_progress.yaml'));
    expect($sample->presentation['dashboard'])->toBe('task_status')
        ->and($sample->initiatives)->toHaveCount(11);
    foreach ($sample->initiatives as $index => $task) {
        $original = $plan->initiatives[$index];
        expect([$task->start_month, $task->end_month])->toBe([$original->start_month, $original->end_month])
            ->and($original->completed_months)->toBeEmpty();
        if ($index < 5) {
            expect($task->completed_months)->not->toBeEmpty()
                ->and(max($task->completed_months))->toBeLessThanOrEqual(19);
        } else {
            expect($task->status())->toBe('on_hold')
                ->and($task->completed_months)->toBeEmpty()
                ->and($task->completed_key_results)->toBeEmpty();
        }
    }
    expect($sample->timeline->dateFor(19)->toDateString())->toBe('2026-12-29')
        ->and(max($sample->initiatives[3]->completed_months))->toBe(19)
        ->and(max($sample->initiatives[4]->completed_months))->toBe(19);
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect(str_replace("\0", '', $page))->toContain('2 of 11 tasks', '3 of 11', '6 of 11', '18.2%', '27.3%', '54.5%', 'DRE requirement unresolved', 'No extension assumed');
});

it('matches FASTrAC task strokes to the dashboard palette without changing progress', function (): void {
    $sample = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_partial_progress.yaml'));
    $render = function () use ($sample): string {
        $pdf = app(WorkPlanRenderer::class)->render($sample);

        $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);

        return explode('Risks, Qualitatives', str_replace("\0", '', $page), 2)[0];
    };
    $page = $render();
    $green = '0.121569 0.627451 0.211765';
    $amber = '0.909804 0.654902 0.156863';
    $red = '0.717647 0.258824 0.180392';
    preg_match_all('/^([0-9. ]+) RG$/m', $page, $colors);
    expect($colors[1])->toBe([$amber, $green, $green, $amber, $amber, $red, $red, $red, $red, $red, $red]);
    $sample->presentation['color_tasks'] = false;
    $plain = $render();
    expect($plain)->not->toContain($red.' RG');
    foreach (['5.000000 -5.000000 re f', '5.000000 -5.000000 re S'] as $marker) {
        expect(substr_count($page, $marker))->toBe(substr_count($plain, $marker));
    }
});

it('distinguishes the DRE blocker from downstream risks under watch', function (): void {
    $sample = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $section = explode('Risks, Qualitatives', str_replace("\0", '', $page), 2)[1];
    preg_match_all('/^([0-9. ]+) RG$/m', $section, $colors);
    $amber = '0.909804 0.654902 0.156863';
    expect($colors[1])->toBe(['0.717647 0.258824 0.180392', $amber, $amber, $amber])
        ->and(substr_count($section, 'DRE blocker'))->toBe(1)
        ->and(substr_count($section, 'DRE watch'))->toBe(3)
        ->and(array_column($sample->risks(), 'dependency_role', 'id'))->toBe([
            'A' => null, 'B' => 'blocker', 'C' => 'watch', 'D' => 'watch', 'E' => 'watch', 'F' => null,
        ]);

    preg_match_all('/^([0-9. ]+) rg\n([0-9.]+) ([0-9.]+) 17\.750000 -9\.000000 re f/m', $section, $cells);
    $red = '0.717647 0.258824 0.180392';
    $bid = 621.5;
    $technical = 659.0;
    $finance = 677.75;
    $operations = 696.5;
    expect($cells[1])->toBe([$red, $red, $amber, $amber, $amber, $amber, $amber, $amber])
        ->and(array_map('floatval', $cells[2]))->toBe([$bid, $technical, $bid, $finance, $bid, $finance, $bid, $operations])
        ->and(array_map('floatval', $cells[3]))->toBe([262.95, 262.95, 253.2, 253.2, 243.45, 243.45, 233.7, 233.7]);
});

it('marks the hold and proposed internal review separately from the bid deadline', function (): void {
    $sample = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    preg_match_all('/^([0-9. ]+) rg\n94\.000000 [0-9.]+ 57\.000000 -9\.000000 re f/m', $page, $cells);
    expect($cells[1])->toBe(['0.717647 0.258824 0.180392', '0.909804 0.654902 0.156863'])
        ->and(str_replace("\0", '', $page))->toContain('DRE hold', 'By 31 Dec', 'proposed internal review', 'Technical should follow up with SBAC and brief Mike Mauleon', '6 Jan 2027 by 9:00 AM');
});

it('maps the proposed relative prototype schedule to six overlapping objectives', function (): void {
    $plan = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_task_7.yaml'));
    expect($plan->timeline->horizon_months)->toBe(21)
        ->and($plan->timeline->start_date)->toBeNull()
        ->and($plan->timeline->periodLabel(1))->toBe('Day 1')
        ->and($plan->initiatives)->toHaveCount(22)
        ->and($plan->dashboard()[0]['current'])->toBe('$0')
        ->and($plan->dashboard()[0]['target'])->toBe('$50,000')
        ->and($plan->dashboard()[1]['current'])->toBe('$0')
        ->and($plan->dashboard()[1]['target'])->toBe('$200,000')
        ->and($plan->initiatives->values()[0]->raci['INV'])->toBe('A/R')
        ->and($plan->summary['Funding'])->toContain('projected cost is $200,000', 'at least $50,000', 'additional funds as needed');

    $groups = [
        'G1' => range(3, 11),
        'G2' => [5, 7, 8, 9, 10, 11, 13, 14, 15, 21, 22],
        'G3' => [5, 6, 8, 9, 10, 11, 12, 16, 17, 18, 21, 22],
        'G4' => [5, 7, 8, 9, 10, 11, 19, 20, 21, 22],
        'G5' => [5, 7, 8, 9, 12, 15, 18, 20, 21, 22],
        'G6' => [1, 2, 3, 4, 10, 11, 12, 21, 22],
    ];
    foreach ($plan->initiatives->values() as $index => $task) {
        $matching = array_filter($groups, fn (array $tasks): bool => in_array($index + 1, $tasks, true));
        expect($task->key_results)->toBe(array_keys($matching))
            ->and(array_intersect($task->raci, ['A', 'A/R']))->toHaveCount(1);
    }
});

it('prints task references in place of ranges while retaining the daily timeline', function (): void {
    $plan = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_task_7.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($plan);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $text = str_replace("\0", '', $page);
    expect($text)->toContain('TOR references', 'Internal control; No numbered clause', 'Day 21', '2.1.4.1', 'Annex B-1,', 'B-2, B-3')
        ->not->toContain('Days 16', 'Days 5');
    foreach ($plan->initiatives as $task) {
        expect($task->tor_references)->not->toBeEmpty();
    }
});

it('counts one startup receipt against both Task 7 targets and limits progress to day three', function (): void {
    $loader = app(OppmYamlLoader::class);
    $sample = $loader->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    $baseline = $loader->load(resource_path('oppm/fastrac_task_7.yaml'));
    expect(array_column($sample->dashboard(), 'current'))->toBe(['$50,000', '$50,000', '0', '0'])
        ->and(array_column($sample->dashboard(), 'target'))->toBe(array_column($baseline->dashboard(), 'target'));
    $statuses = [];
    foreach ($sample->initiatives as $task) {
        expect($task->completed_months)->toBe($task->start_month > 3 ? [] : range($task->start_month, min(3, $task->end_month)));
        $statuses[] = $task->status();
    }
    expect(array_count_values($statuses))->toBe(['complete' => 3, 'in_progress' => 9, 'not_started' => 10]);
});

it('fits Task 7 status colors and references inside the 22-row grid', function (): void {
    $sample = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $grid = explode('Risks, Qualitatives', str_replace("\0", '', $page), 2)[0];
    preg_match_all('/^([0-9. ]+) RG$/m', $grid, $colors);
    expect(array_count_values($colors[1]))->toBe([
        '0.121569 0.627451 0.211765' => 3,
        '0.909804 0.654902 0.156863' => 9,
        '0.549020 0.580392 0.607843' => 10,
    ])->and(substr_count($grid, '37.000000 -9.000000 re f'))->toBe(22)
        ->and($grid)->toContain('TOR references', 'Completed', 'In progress', 'Not started', '2.1.4.1');
});

it('colors the Day 3 risk matrix by status without changing the baseline', function (): void {
    $loader = app(OppmYamlLoader::class);
    $sample = $loader->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    $baseline = $loader->load(resource_path('oppm/fastrac_task_7.yaml'));
    expect(array_column($baseline->risks(), 'status'))->toBe(array_fill(0, 6, null));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $section = explode('Risks, Qualitatives', str_replace("\0", '', $page), 2)[1];
    preg_match_all('/^([0-9. ]+) RG$/m', $section, $colors);
    $green = '0.121569 0.627451 0.211765';
    $amber = '0.909804 0.654902 0.156863';
    $red = '0.717647 0.258824 0.180392';
    expect($colors[1])->toBe([$green, $amber, $red, $amber, $amber, $red])
        ->and(substr_count($section, 'Resolved'))->toBe(1)
        ->and(substr_count($section, 'Pending'))->toBe(3)
        ->and(substr_count($section, 'Immediate attention'))->toBe(2)
        ->and(substr_count($section, '14.625000 -9.000000 re f'))->toBe(14);
});

it('flags both urgent Day 3 risks with owners and internal action dates in the summary', function (): void {
    $sample = app(OppmYamlLoader::class)->load(resource_path('oppm/fastrac_task_7_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    preg_match_all('/^([0-9. ]+) rg\n94\.000000 [0-9.]+ 57\.000000 -9\.000000 re f/m', $page, $cells);
    $red = '0.717647 0.258824 0.180392';
    expect($cells[1])->toBe(['0.121569 0.627451 0.211765', '0.909804 0.654902 0.156863', $red, $red])
        ->and(str_replace("\0", '', $page))->toContain('Risk F', 'By Day 3, Engineering and QA', 'Lester Hurtado decides', 'Risk C', 'By Day 4, QA', 'Lester Hurtado asks COMELEC');
});
