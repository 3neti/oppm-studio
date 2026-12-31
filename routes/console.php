<?php

use App\Services\ActivityArchive;
use App\Services\BetaActivity;
use App\Services\KwycReferenceRenderer;
use App\Services\OppmYamlLoader;
use App\Services\WorkPlanRenderer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('oppm:kwyc', function (KwycReferenceRenderer $renderer): void {
    $path = storage_path('app/oppm/kwyc.pdf');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $renderer->render());
    $this->info($path);
})->purpose('Reproduce the KwYC Check Excel reference in TCPDF');

Artisan::command('oppm:hptf {--a3} {--sample : Render the partial progress simulation}', function (OppmYamlLoader $loader, WorkPlanRenderer $renderer): void {
    $sample = $this->option('sample');
    $input = $sample ? 'hptf_partial_progress.yaml' : 'hptf_oppm.yaml';
    $data = $loader->load(resource_path('oppm/'.$input));
    $a3 = $this->option('a3');
    $name = $sample ? 'hptf-partial-progress' : 'hptf-work-plan';
    $path = storage_path('app/oppm/'.$name.($a3 ? '-a3' : '').'.pdf');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $renderer->render($data, $a3));
    $this->info($path);
})->purpose('Render HPTF using the approved KwYC grid');

Artisan::command('oppm:activity {--history : Return thirteen calendar months of daily totals} {--compact : Compress the operator response}', function (BetaActivity $activity, ActivityArchive $archive): void {
    $archive->prune();
    $json = json_encode($this->option('history') ? ['days' => $archive->days()] : $activity->week(), JSON_THROW_ON_ERROR);
    $this->line($this->option('compact') ? 'gzip:'.base64_encode(gzencode($json)) : $json);
})->purpose('Read anonymous beta session totals');
