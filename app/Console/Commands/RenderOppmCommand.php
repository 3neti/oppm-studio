<?php

namespace App\Console\Commands;

use App\Actions\RenderOppmPdf;
use Illuminate\Console\Command;

class RenderOppmCommand extends Command
{
    protected $signature = 'oppm:render
        {input : Path to the OPPM YAML file}
        {--output= : Optional output PDF path}';

    protected $description = 'Render an OPPM YAML file into a PDF.';

    public function handle(RenderOppmPdf $render): int
    {
        $input = base_path($this->argument('input'));

        $output = $this->option('output')
            ? base_path($this->option('output'))
            : storage_path('app/oppm/'.pathinfo($input, PATHINFO_FILENAME).'.pdf');

        $render->handle($input, $output);

        $this->info("OPPM PDF generated: {$output}");

        return self::SUCCESS;
    }
}
