<?php

namespace App\Actions;

use App\Services\OppmPdfRenderer;
use App\Services\OppmYamlLoader;

class RenderOppmPdf
{
    public function __construct(
        protected OppmYamlLoader $loader,
        protected OppmPdfRenderer $renderer,
    ) {}

    public function handle(string $inputPath, string $outputPath): string
    {
        $data = $this->loader->load($inputPath);

        return $this->renderer->render($data, $outputPath);
    }
}
