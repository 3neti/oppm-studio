<?php

use App\Services\HptfRiskCommentary;
use App\Services\OppmYamlLoader;
use App\Services\WorkPlanRenderer;

it('preserves HPTF thresholds, joint ownership and dashboard figures', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_oppm.yaml'));
    expect($data->risks()[2]['owner'])->toBe('LGU/PAG')
        ->and($data->risks()[3]['target_or_threshold'])->toContain('PHP 500M')
        ->and($data->dashboard())->toHaveCount(8)
        ->and($data->dashboard()[7])->toMatchArray(['current' => '0%', 'target' => '100%']);
});

it('renders all HPTF tasks, months and dashboard measures on one landscape sheet', function (bool $a3, string $width): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_oppm.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($data, $a3);
    expect($pdf)->toContain('/MediaBox [0.000000 0.000000 '.$width);
    expect(preg_match_all('~/Type\\s*/Page\\b~', $pdf))->toBe(1);

    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $labels = str_replace("\0", '', $page);
    foreach ($data->initiatives as $task) {
        expect($labels)->toContain($task->title);
    }
    foreach (range(1, 24) as $month) {
        expect($labels)->toContain("Month $month)");
    }
    foreach ($data->dashboard as $item) {
        expect($labels)->toContain($item->target, $item->current);
    }
})->with([[false, '841.8'], [true, '1190.55']]);

it('scales current bars against each separate target and leaves zero empty', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_oppm.yaml'));
    $data->dashboard[1]->current = 'PHP 125,000,000';
    $data->dashboard[3]->current = '250';
    $data->dashboard[7]->current = '75%';

    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect(str_replace("\0", '', $page))->toContain('Capital committed', 'Production', 'Takeout', 'Investor repayment');
    expect($page)->toContain(
        '432.000000 130.200000 33.500000 -5.000000 re',
        '432.000000 114.200000 67.000000 -5.000000 re',
        '432.000000 82.200000 100.500000 -5.000000 re',
    );
    expect(substr_count($page, '432.000000 98.200000 '))->toBe(1);
});

it('renders the separate simulation at 80, 60, 40 and 20 percent of the original targets', function (): void {
    $loader = app(OppmYamlLoader::class);
    $sample = $loader->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $original = $loader->load(resource_path('oppm/hptf_oppm.yaml'));
    expect(array_column($sample->dashboard(), 'target'))->toBe(array_column($original->dashboard(), 'target'));
    $pdf = app(WorkPlanRenderer::class)->render($sample);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect($page)->toContain(
        '432.000000 130.200000 107.200000 -5.000000 re',
        '432.000000 114.200000 80.400000 -5.000000 re',
        '432.000000 98.200000 53.600000 -5.000000 re',
        '432.000000 82.200000 26.800000 -5.000000 re',
    );
});

it('fills only completed objective and month markers in the main grid', function (string $file, int $circles, int $squares): void {
    $data = app(OppmYamlLoader::class)->load(resource_path("oppm/{$file}.yaml"));
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);

    /** Stop at the final scheduled square, before the separate risk owner dots. */
    $grid = substr($page, 0, strrpos($page, ' 5.000000 -5.000000 re '.'S') + strlen(' 5.000000 -5.000000 re S'));
    expect(substr_count($grid, " c\nf\n"))->toBe($circles)
        ->and(substr_count($grid, " c\nS\n"))->toBe(19 - $circles)
        ->and(substr_count($grid, ' 5.000000 -5.000000 re f'))->toBe($squares)
        ->and(substr_count($grid, ' 5.000000 -5.000000 re S'))->toBe(55 - $squares);
})->with([['hptf_oppm', 0, 0], ['hptf_partial_progress', 11, 45]]);

it('positions direct and indirect risk circles only in the mapped objective cells', function (string $file, array $expected): void {
    $data = app(OppmYamlLoader::class)->load(resource_path("oppm/{$file}.yaml"));
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);

    /** Circle paths begin at their rightmost point, measured from the PDF bottom left. */
    preg_match_all('/^([\d.]+) ([\d.]+) m\n(?:[\d. ]+ c\n)+([fS])$/m', $page, $paths, PREG_SET_ORDER);
    $cells = [];
    foreach ($paths as [, $x, $y, $paint]) {
        if ($x < 93 && $y > 215 && $y < 273) {
            $row = chr(65 + (int) round((267.8 - $y) / 9.75));
            $column = 1 + (int) round(($x - 45) / 11.4);
            $cells[$row.$column] = $paint;
        }
    }
    expect($cells)->toBe($expected);
})->with([
    ['hptf_oppm', []],
    ['hptf_partial_progress', [
        'A1' => 'f', 'A2' => 'S',
        'B1' => 'f', 'B2' => 'S', 'B3' => 'f',
        'C1' => 'S', 'C4' => 'f', 'C5' => 'S',
        'D2' => 'f', 'D3' => 'S',
        'E3' => 'f', 'E4' => 'S', 'E5' => 'S',
        'F4' => 'f', 'F5' => 'S',
    ]],
]);

it('places each simulated risk assignment under the correct stakeholder', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    preg_match_all('/BT ([\d.]+) ([\d.]+) Td \\[\\(([RACI])\\)\\]/', str_replace("\0", '', $page), $matches, PREG_SET_ORDER);
    $rows = [];
    foreach ($matches as [, $x, $y, $role]) {
        if ($x > 621 && $y > 215 && $y < 273) {
            $row = (int) round((265.2 - $y) / 9.75);
            $column = (int) floor(($x - 621) / 15.625);
            $rows[$row][$column] = $role;
        }
    }
    expect(array_column($data->stakeholders(), 'code'))->toBe(['LGU', 'ARR', 'INV', 'CON', 'PAG', 'TRU'])
        ->and($rows)->toBe(array_map('str_split', ['RAICCI', 'ACIRCI', 'ACIIRI', 'IARIIC', 'CAIRIC', 'CRIIAC']));
});

it('updates the forecast with simulated production and takeouts', function (int $units, int $takeouts, string $forecast): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $data->dashboard[3]->current = (string) $units;
    $data->dashboard[5]->current = (string) $takeouts;
    $data->dashboard[6]->current = ($takeouts / 5).'%';
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    expect(str_replace("\0", '', $page))->toContain(
        '6 of 11 initiatives complete', 'PHP 400,000,000 of PHP 500,000,000',
        "{$units} of 500 units", "{$takeouts} of 475", 'Investor repayment at 20%',
        $forecast
    );
})->with([
    [300, 190, '285 more takeouts needed. If all 110 pending units convert, 175 must come from new production'],
    [350, 250, '225 more takeouts needed. If all 100 pending units convert, 125 must come from new production'],
    [500, 475, 'The takeout target has been met.'],
]);

it('changes the review priorities when the matrix, open work or dashboard changes', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $commentary = new HptfRiskCommentary;
    expect($commentary->describe($data))->toContain('Takeouts at 40%', '2 linked initiatives', 'buyer eligibility (C)', 'takeout conversion (F)', 'Investor repayment may be affected');

    $data->risks[2]->objective_impact = [];
    expect($commentary->describe($data))->not->toContain('buyer eligibility');
    $data->initiatives[8]->completed_months = range(14, 22);
    $data->initiatives[8]->completed_key_results = ['KR3', 'KR4'];
    expect($commentary->describe($data))->toContain('1 linked initiative remains open');

    $data->dashboard[5]->current = '475';
    expect($commentary->describe($data))->toContain('Production at 60%', 'construction schedules (E)');
    $data->dashboard[3]->current = '500';
    $data->dashboard[1]->current = 'PHP 500,000,000';
    expect($commentary->describe($data))->toContain('Investor repayment at 20%');
    $data->dashboard[7]->current = '100%';
    expect($commentary->describe($data))->toContain('All four dashboard targets have been met');
});

it('uses each selected risk RACI row for the review action', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $commentary = new HptfRiskCommentary;
    expect($commentary->describe($data))->toContain(
        'Review buyer eligibility (C) by 31 Oct 2028 (M22) — PAG (R), LGU (A).',
        'Review takeout conversion (F) by 31 Dec 2028 (M24) — ARR (R), PAG (A).'
    );

    $data->risks[2]->raci = ['CON' => 'A/R', 'TRU' => 'R', 'ARR' => 'I'];
    $data->risks[5]->raci = ['LGU' => 'C'];
    expect($commentary->describe($data))->toContain(
        'Review buyer eligibility (C) by 31 Oct 2028 (M22) — CON/TRU (R), CON (A).',
        'Review takeout conversion (F) by 31 Dec 2028 (M24) — Unassigned (R), Unassigned (A).'
    )->not->toContain('ARR (R)', 'LGU (A)');
});

it('moves reviews with the next incomplete month and the linked activity deadline', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $commentary = new HptfRiskCommentary;
    $data->initiatives[9]->completed_months = [20, 21, 22];
    expect($commentary->describe($data))->toContain('by 30 Nov 2028 (M23)', 'by 31 Dec 2028 (M24)');

    $data->timeline->start_date = '2026-03-01';
    expect($commentary->describe($data))->toContain('by 31 Jan 2028 (M23)', 'by 29 Feb 2028 (M24)');
    $data->timeline->start_date = null;
    expect($commentary->describe($data))->toContain('by M23', 'by M24');
    $data->initiatives[9]->completed_months = range(20, 24);
    expect($commentary->describe($data))->toContain('review date needed')->not->toContain('by M23');
});

it('keeps both dated actions and the downstream risk in the four summary rows', function (): void {
    $data = app(OppmYamlLoader::class)->load(resource_path('oppm/hptf_partial_progress.yaml'));
    $pdf = app(WorkPlanRenderer::class)->render($data);
    $page = gzuncompress(explode('endstream', explode("stream\n", $pdf, 2)[1], 2)[0]);
    $text = str_replace(["\0", '\\(', '\\)'], ['', '(', ')'], $page);
    expect($text)->toContain('Progress', 'Performance', 'Actions', 'Forecast',
        'Review buyer eligibility (C) by 31 Oct 2028 (M22)', 'PAG (R), LGU (A)',
        'Review takeout conversion (F) by 31 Dec 2028 (M24)', 'ARR (R), PAG (A)',
        'Investor repayment may be affected.');
    expect(substr_count($text, ' 38.450000 Td'))->toBe(3);
});
