<?php

namespace App\Console\Commands;

use App\Actions\RenderOppmPdf;
use Illuminate\Console\Command;

class RenderOppmCommand extends Command
{
    protected $signature = 'oppm:render
        {input : Path to the OPPM YAML file}
        {--size= : Override YAML page size with A4 or A3}
        {--legacy : Use the original A3 renderer}
        {--output= : Optional output PDF path}';

    protected $description = 'Render an OPPM YAML file into a PDF.';

    public function handle(RenderOppmPdf $render): int
    {
        $input = $this->resolvePath($this->argument('input'));

        $output = $this->option('output')
            ? $this->resolvePath($this->option('output'))
            : storage_path('app/oppm/'.pathinfo($input, PATHINFO_FILENAME).'.pdf');

        if (strtolower(pathinfo($output, PATHINFO_EXTENSION)) !== 'pdf') {
            $this->error('The output path must end in .pdf.');

            return self::FAILURE;
        }
        try {
            $render->handle($input, $output, $this->option('size'), $this->option('legacy'));
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("OPPM PDF generated: {$output}");

        return self::SUCCESS;
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
    }
}
