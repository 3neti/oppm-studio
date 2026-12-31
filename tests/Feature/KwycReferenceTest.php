<?php

use App\Services\KwycReferenceRenderer;
use App\Services\SheetPdf;
use App\Services\WorkPlanRenderer;
use Illuminate\Support\Facades\File;

it('draws the KwYC plan as a single landscape A4 vector page', function (): void {
    $pdf = app(KwycReferenceRenderer::class)->render();

    expect($pdf)->toStartWith('%PDF-')
        ->toContain('/MediaBox [0.000000 0.000000 841.800000 595.200000]')
        ->not->toContain('/Subtype /Image');
    expect(preg_match_all('~/Type\\s*/Page\\b~', $pdf))->toBe(1);
});

it('preserves the Excel matrix and corrects the timeline in reading order', function (): void {
    $layout = File::json(resource_path('oppm/kwyc/layout.json'));
    $months = collect($layout['labels'])
        ->filter(fn (array $label): bool => str_starts_with($label[7], 'Month '))
        ->sortBy(0)->pluck(7)->all();

    expect($months)->toBe(array_map(fn (int $month): string => "Month $month", range(1, 12)))
        ->and(array_column($layout['labels'], 7))->toContain('Intellectual Property')
        ->and(array_count_values(array_column($layout['markers'], 2)))->toEqual([
            'dot' => 19, 'ring' => 31, 'solid' => 18, 'outline' => 25,
        ]);
});

it('draws both full diagonals and a level divider from the center to the right edge', function (): void {
    $pdf = app(KwycReferenceRenderer::class)->render();

    /** TCPDF writes page coordinates from the lower left in the first compressed stream. */
    $page = pdfPageCommands($pdf);

    expect($page)->toContain(
        "1.000000 w\n93.000000 204.450000 m\n350.250000 65.700000 l",
        "93.000000 65.700000 m\n350.250000 204.450000 l",
        "1.500000 w\n221.625000 135.075000 m\n715.500000 135.075000 l",
    );
});

it('embeds the bundled sheet fonts and uses the same title width on the web', function (): void {
    expect(app(KwycReferenceRenderer::class)->render())
        ->toContain('+Arimo-Regular', '+Arimo-Bold', '+Arimo-Italic', '+Arimo-BoldItalic', '+OpenSans-Regular', '/FontFile2');

    $labels = collect(app(WorkPlanRenderer::class)->canvas(null)->elements)->where('tag', 'text');
    $titles = $labels->where('text', 'Work Plan');
    expect($titles)->toHaveCount(2);
    foreach ($titles as $title) {
        expect($title['attrs']['font-family'])->toBe('Open Sans, sans-serif')
            ->and($title['attrs']['textLength'])->toEqualWithDelta(38.085, 0.01);
    }
    expect($labels->where('text', '!=', 'Work Plan')->pluck('attrs.font-family')->unique()->values()->all())->toBe(['Arimo, sans-serif']);
});

it('renders with generated core fonts when sheet fonts are unavailable', function (): void {
    config(['app.oppm_font_directory' => storage_path('framework/testing/absent-fonts')]);

    $pdf = app(KwycReferenceRenderer::class)->render();

    expect($pdf)->toContain('/BaseFont /Helvetica')
        ->and(pdfPageCommands($pdf))->toContain('KwYC Check', 'Work Plan');
});

it('loads font metrics outside the web entry point for both renderers', function (): void {
    $cwd = getcwd();
    $script = $_SERVER['SCRIPT_FILENAME'];
    try {
        chdir(public_path());
        $_SERVER['SCRIPT_FILENAME'] = public_path('index.php');
        $renderer = app(WorkPlanRenderer::class);
        expect($renderer->canvas(null)->elements)->not->toBeEmpty()
            ->and($renderer->render(blank: true))->toContain('+Arimo-Regular', '+OpenSans-Regular');
    } finally {
        chdir($cwd);
        $_SERVER['SCRIPT_FILENAME'] = $script;
    }
});

it('accepts a font directory created by a concurrent gallery request', function (): void {
    File::ensureDirectoryExists(SheetPdf::fontCache());
    File::partialMock();
    File::shouldReceive('isDirectory')->with(SheetPdf::fontCache())->andReturn(false, true);
    File::shouldReceive('makeDirectory')->once()->with(SheetPdf::fontCache(), 0755, true, true)->andReturn(false);

    expect(app(KwycReferenceRenderer::class)->render())->toContain('+Arimo-Regular');
});
