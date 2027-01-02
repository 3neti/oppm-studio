<?php

namespace App\Services;

use App\Data\OppmData;
use Illuminate\Http\Response;
use RuntimeException;
use ZipArchive;

final readonly class ExecutionCopies
{
    public function __construct(private WorkPlanRenderer $renderer) {}

    /** @param array<string,mixed> $mapping */
    public function export(OppmData $plan, array $mapping, bool $store, ?int $task, string $name, string $copy, string $disposition): Response
    {
        $board = $name.'-board-A3.pdf';
        $presenter = $name.'-PRIVATE-presenter-A3.pdf';
        $filename = match ($copy) {
            'board' => $board,
            'presenter' => $presenter,
            'pair' => $name.'-PRIVATE-review-copies.zip',
            default => $name.'-execution-map-A3.pdf',
        };
        $content = match ($copy) {
            'board' => $this->renderer->render($plan, true),
            'pair' => $this->bundle([
                $board => $this->renderer->render($plan, true),
                $presenter => $this->renderer->annotatedMap($plan, $mapping, $store, $task, true),
            ]),
            default => $this->renderer->annotatedMap($plan, $mapping, $store, $task, $copy === 'presenter'),
        };

        return response($content, 200, [
            'Content-Type' => $copy === 'pair' ? 'application/zip' : 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => ($copy === 'pair' ? 'attachment' : $disposition).'; filename="'.$filename.'"',
        ]);
    }

    /** @param array<string,string> $files */
    private function bundle(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'oppm-');
        if ($path === false) {
            throw new RuntimeException('Cannot allocate the review archive.');
        }
        try {
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open the review archive.');
            }
            foreach ($files as $filename => $contents) {
                if (! $archive->addFromString($filename, $contents)) {
                    throw new RuntimeException('Cannot add the review copy.');
                }
            }
            if (! $archive->close() || ($contents = file_get_contents($path)) === false) {
                throw new RuntimeException('Cannot finish the review archive.');
            }

            return $contents;
        } finally {
            unlink($path);
        }
    }
}
