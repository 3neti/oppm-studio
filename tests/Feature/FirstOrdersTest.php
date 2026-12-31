<?php

use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use App\Services\WorkPlanRenderer;

it('opens each store review in Studio and renders the one-page scorecard', function (int $day, int $complete, int $replies, int $orders, string $followUp): void {
    $draft = app(StudioYaml::class)->import(file_get_contents(resource_path("oppm/first_100_orders_day_{$day}.yaml")));
    $plan = app(StudioPlanBuilder::class)->guestPlan($draft);
    $source = $draft['source'];
    expect($source['header']['date'])->toBe("Day $day of 30")
        ->and($source['timeline']['periods'])->toBe(30)
        ->and($source['risks'][0]['status'])->toBe($followUp)
        ->and(array_column($source['dashboard'], 'current'))->toBe([$day === 1 ? 0 : 8, $replies, $orders])
        ->and(array_column($source['dashboard'], 'target'))->toBe([8, 45, 100]);
    $tasks = collect($plan->initiatives->all());
    expect($tasks->filter(fn ($task) => $task->status() === 'complete'))->toHaveCount($complete);
    foreach ($tasks as $task) {
        $through = min($task->end_month, $day);
        expect($task->completed_months)->toBe($day === 1 || $through < $task->start_month ? [] : range($task->start_month, $through));
    }
    $pdf = app(WorkPlanRenderer::class)->render($plan, true);
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
        ->and(str_replace("\0", '', pdfPageCommands($pdf)))->toContain("Day $day of 30", "$complete of 16 tasks complete");
})->with([[1, 0, 0, 0, 'pending'], [14, 9, 30, 24, 'immediate'], [21, 11, 45, 49, 'resolved']]);
