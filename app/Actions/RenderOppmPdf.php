<?php

namespace App\Actions;

use App\Services\OppmPdfRenderer;
use App\Services\OppmYamlLoader;
use App\Services\WorkPlanRenderer;
use Illuminate\Support\Facades\File;
use RuntimeException;

class RenderOppmPdf
{
    public function __construct(
        protected OppmYamlLoader $loader,
        protected OppmPdfRenderer $legacyRenderer,
        protected WorkPlanRenderer $renderer,
    ) {}

    public function handle(string $inputPath, string $outputPath, ?string $size = null, bool $legacy = false): string
    {
        $data = $this->loader->load($inputPath);

        if ($legacy) {
            return $this->legacyRenderer->render($data, $outputPath);
        }
        $size = strtoupper($size ?? $data->page['size'] ?? 'A4');
        if (! in_array($size, ['A3', 'A4'], true)) {
            throw new RuntimeException('Choose A3 or A4.');
        }
        $pdf = $this->renderer->render($data, $size === 'A3');
        File::ensureDirectoryExists(dirname($outputPath));
        if (File::put($outputPath, $pdf) === false) {
            throw new RuntimeException("Cannot write {$outputPath}");
        }

        return $outputPath;
    }
}
